<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Exceptions\OfflineTillException;
use App\Fiscal\Models\FiscalDevice;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\GlJournal;
use App\Models\NumberSequence;
use App\Models\OfflineSale;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\TillShift;
use App\Models\Till;
use App\Models\User;
use App\Platform\Services\PlatformRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Selling without internet, the server's side (docs/product/13-selling-offline.md).
 * What a till sends has already happened at the counter: it is written down
 * first and never thrown away, then saved as an ordinary invoice.
 */
class OfflineTillService
{
    private const PAGE = 2000;

    public function __construct(
        private readonly PricingService $pricing,
        private readonly SalesPostingService $sales,
        private readonly SettingsService $settings,
        private readonly BusinessRules $rules,
        private readonly CurrencyService $currency,
        private readonly AuditLogService $audit,
        private readonly PartTax $tax,
    ) {}

    /** @return array{till:Till,secret:string} the secret is shown once, to the PC itself */
    public function register(Branch $branch, string $name, User $by): array
    {
        if (FiscalDevice::where('branch_id', $branch->id)->whereNotNull('starts_on')->exists()) {
            // The key that signs a fiscal receipt is on the server (docs/product/15 §15.8).
            throw new OfflineTillException("{$branch->name} gives fiscal receipts, and those cannot be made without internet yet.");
        }
        $secret = Str::random(48);
        $till = DB::transaction(function () use ($branch, $name, $by, $secret) {
            $last = Till::lockForUpdate()->max('id') ?? 0;

            return Till::create(['branch_id' => $branch->id, 'name' => $name, 'code' => 'T'.($last + 1), 'secret' => hash('sha256', $secret), 'registered_by' => $by->id, 'last_seen_at' => now()]);
        });
        $this->audit->record('sales.till_registered', $till, after: ['name' => $name, 'code' => $till->code], userId: $by->id, branchId: $branch->id);

        return ['till' => $till, 'secret' => $secret];
    }

    public function find(?int $id, ?string $secret): ?Till
    {
        $till = $id ? Till::find($id) : null;

        return $till && $secret && hash_equals($till->secret, hash('sha256', $secret)) ? $till : null;
    }

    public function seen(Till $till, int $waiting): void
    {
        $till->update(['last_seen_at' => now(), 'waiting' => max(0, $waiting)]);
    }

    /** Everything about the shop the offline till needs, without costs, customers or balances. */
    public function shop(Till $till): array
    {
        $identity = app(DocumentIdentityService::class)->for($till->branch);

        return [
            'till' => $till->only(['id', 'name', 'code', 'branch_id']),
            'branch' => $till->branch->name,
            'prefix' => $this->prefix($till),
            'last_number' => $till->last_number,
            'customer_id' => Customer::walkIn()->id,
            'vat_rate' => $this->pricing->vatRate(),
            'currency' => $this->currency->base()?->symbol ?? '',
            'max_discount' => (float) $this->settings->get('sales.max_discount_without_approval', $till->branch_id),
            'days' => min((int) $this->settings->get('offline.days_allowed'), tenant() ? app(PlatformRules::class)->int('offline_days') : 90),
            'full_invoice_over' => (float) $this->settings->get('offline.full_invoice_over'),
            'slip' => [
                'name' => $identity['trading_name'] ?: $identity['name'], 'address' => collect([$identity['address'], $identity['city']])->filter()->join(', '),
                'phone' => $identity['phone'], 'vat_number' => $identity['vat_number'], 'footer' => (string) $this->settings->get('documents.invoice_footer_text', $till->branch_id),
            ],
        ];
    }

    /** One page of parts, by id. @return array{parts:list<array>,next:?int} */
    public function parts(Till $till, int $after): array
    {
        $parts = Part::active()->where('id', '>', $after)->orderBy('id')->limit(self::PAGE)->get(['id', 'part_number', 'description', 'oem_number', 'barcode_ean', 'barcode_code128', 'deposit_amount']);
        $ids = $parts->pluck('id')->all();
        $prices = $this->pricing->many($ids, Customer::walkIn(), $till->branch_id);
        $stock = StockLevel::with('binLocation:id,code')->where('branch_id', $till->branch_id)->whereIn('part_id', $ids)->get()->keyBy('part_id');
        $most = (float) $this->settings->get('sales.max_discount_without_approval', $till->branch_id);

        $deposits = app(FeatureService::class)->enabled('sales.cores', $till->branch_id);

        $tax = $this->tax->many($ids);

        return [
            'parts' => $parts->map(fn (Part $p) => [
                'vat_type' => $tax[$p->id]['vat_type'],
                'id' => $p->id, 'number' => $p->part_number, 'name' => $p->description,
                'codes' => array_values(array_unique(array_filter([$p->barcode_ean, $p->barcode_code128, $p->oem_number]))),
                'price' => $prices[$p->id]['price'],
                'discount' => $this->discountAllowed($prices[$p->id], $most, $till->branch_id),
                'stock' => (float) ($stock->get($p->id)?->qty_available ?? 0), 'bin' => $stock->get($p->id)?->binLocation?->code,
                'deposit' => $deposits ? (float) $p->deposit_amount : 0.0, // a reminder only: a deposit is taken with the internet
            ])->all(),
            'next' => $parts->count() === self::PAGE ? $parts->last()->id : null,
        ];
    }

    /**
     * Take in one sale. Safe to send again: the same key gives the same answer.
     *
     * @return array{key:string,status:string,number:?string}
     */
    public function receive(Till $till, array $sale, User $sender): array
    {
        $key = is_string($sale['key'] ?? null) ? $sale['key'] : '';
        if (! preg_match('/^[A-Za-z0-9-]{16,40}$/', $key)) {
            return ['key' => $key, 'status' => 'unreadable', 'number' => null];
        }
        try {
            $row = OfflineSale::firstOrCreate(['sale_key' => $key], [
                'till_id' => $till->id, 'branch_id' => $till->branch_id, 'number' => Str::limit((string) ($sale['number'] ?? '?'), 40, ''),
                'sold_at' => $this->soldAt($sale)[0], 'total' => is_numeric($sale['total'] ?? null) ? round((float) $sale['total'], 2) : 0, 'payload' => $sale,
                'seller_id' => $this->seller($till, $sale, $sender)->id, 'sent_by' => $sender->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            $row = OfflineSale::where('sale_key', $key)->firstOrFail();
        }
        if ((int) $row->till_id === (int) $till->id && preg_match('/^'.preg_quote($this->prefix($till), '/').'(\d+)$/', $row->number, $m)) {
            Till::whereKey($till->id)->where('last_number', '<', (int) $m[1])->update(['last_number' => (int) $m[1]]);
        }
        $this->save($row);

        return ['key' => $key, 'status' => $row->status, 'number' => $row->document?->document_number];
    }

    /** Make the invoice. A reason it cannot be made stays on the row for a person to read. */
    public function save(OfflineSale $row): void
    {
        if ($row->status === 'saved') {
            return;
        }
        try {
            DB::transaction(function () use ($row) {
                $fresh = OfflineSale::lockForUpdate()->findOrFail($row->id);
                if ($fresh->status !== 'saved') {
                    [$document, $remarks] = $this->invoice($fresh);
                    $fresh->update(['status' => 'saved', 'document_id' => $document->id, 'remarks' => $remarks ?: null]);
                }
            });
        } catch (Throwable $e) {
            if (! $e instanceof DomainException && ! $e instanceof InvalidArgumentException) {
                Log::error('sales.offline_sale_failed', ['offline_sale' => $row->id, 'error' => $e->getMessage()]);
            }
            $row->update(['status' => 'stopped', 'remarks' => [match (true) {
                $e instanceof DomainException => $e->userMessage(),
                $e instanceof InvalidArgumentException => $e->getMessage(),
                default => 'The system could not save this sale. Press Try again, or ask for help.',
            }]]);
        }
        $row->refresh();
    }

    /** @return array{0:SalesDocument,1:list<string>} */
    private function invoice(OfflineSale $row): array
    {
        $sale = $this->readable($row->payload);
        $till = $row->till;
        $remarks = [];
        if ($already = SalesDocument::where('sale_key', $row->sale_key)->first()) {
            // The line dropped after the server had saved it, before the till heard so.
            if (abs((float) $already->total_incl - (float) $row->total) > 0.05) {
                throw new InvalidArgumentException("This sale started as {$already->document_number} for ".$this->currency->say((float) $already->total_incl).', but the slip is for '.$this->currency->say((float) $row->total).'. Look at both with the cashier.');
            }

            return [$already, ["The slip of the customer says {$row->number}. It is the same sale as {$already->document_number}."]];
        }

        [$at, $clock] = $this->soldAt($sale);
        if ($clock) {
            $remarks[] = 'The clock of the PC was wrong, so today is used as the date.';
        }
        if (! $till->is_active) {
            $remarks[] = "{$till->name} had been stopped when it sent this sale.";
        }
        if (abs((float) $sale['vat_rate'] - $this->pricing->vatRate()) > 0.001) {
            $remarks[] = "VAT on the slip is {$sale['vat_rate']}%, now it is {$this->pricing->vatRate()}%.";
        }
        $customer = Customer::find($sale['customer_id'] ?? 0) ?? Customer::walkIn();
        $most = (float) $this->settings->get('sales.max_discount_without_approval', $till->branch_id);
        $prices = $this->pricing->many(array_column($sale['lines'], 'part_id'), $customer, $till->branch_id);
        $names = Part::withTrashed()->whereIn('id', array_column($sale['lines'], 'part_id'))->pluck('part_number', 'id');
        foreach ($sale['lines'] as $line) {
            $name = $names[$line['part_id']] ?? throw new InvalidArgumentException('One of the parts is not in the system any more.');
            $now = $prices[$line['part_id']];
            if ($now['price'] !== null && abs($now['price'] - $line['unit_price']) > 0.01) {
                $remarks[] = "{$name}: sold at ".$this->currency->say($line['unit_price']).', the price now is '.$this->currency->say($now['price']).' (both before VAT).';
            }
            if ($line['discount_pct'] > $most + 0.001) {
                $remarks[] = "{$name}: {$line['discount_pct']}% discount, more than the {$most}% allowed.";
            }
            if ($this->rules->priceTooLow($line['unit_price'] * (1 - $line['discount_pct'] / 100), $now['cost'], $till->branch_id, $now['min_markup'])) {
                $remarks[] = "{$name}: sold under the lowest price of the shop.";
            }
        }
        $number = $row->number;
        if (SalesDocument::where('document_number', $number)->exists()) {
            $number = Str::limit($number, 24, '').'-'.strtoupper(Str::random(4));
            $remarks[] = "The number {$row->number} was used before, so this one is saved as {$number}.";
        }

        $invoice = $this->sales->postInvoice($customer, $till->branch_id, $sale['lines'], $sale['payments'], $row->seller_id, null,
            ['sale_key' => $row->sale_key], ['number' => $number, 'at' => $at, 'vat_rate' => (float) $sale['vat_rate']]);

        $journal = GlJournal::findOrFail($invoice->gl_journal_id);
        if ($journal->till_shift_id && $row->seller && ($shift = TillShift::findOrFail($journal->till_shift_id))->closed_at) {
            app(TillShiftService::class)->settle($shift, $row->seller, "Sale without internet {$number} came in later");
            $remarks[] = 'The shift of the cashier was ended before this sale came in. Its difference is worked out again.';
        }
        if (! $journal->journal_date->isSameDay($at)) {
            $remarks[] = 'Its month is closed, so it counts in the books of today.';
        }
        foreach (StockLevel::where('branch_id', $till->branch_id)->whereIn('part_id', array_column($sale['lines'], 'part_id'))->where('qty_on_hand', '<', 0)->get() as $level) {
            $remarks[] = "{$names[$level->part_id]}: the system now has ".(0 + (float) $level->qty_on_hand).'. Count the shelf.';
        }

        return [$invoice, $remarks];
    }

    /** What a till sent, checked for shape. Amounts must agree with each other; the slip is not changed. */
    private function readable(array $sale): array
    {
        $check = Validator::make($sale, [
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:50'],
            'customer_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.part_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.excl' => ['required', 'numeric', 'min:0'],
            'lines.*.vat' => ['required', 'numeric', 'min:0'],
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            'payments.*.method' => ['required', 'in:cash,card'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.tendered' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ]);
        if ($check->fails()) {
            throw new InvalidArgumentException('The till sent this sale damaged. Type it in from the slip.');
        }
        $sale = ['at' => $sale['at'] ?? null] + $check->validated();
        $sale['lines'] = array_map(fn ($l) => ['part_id' => (int) $l['part_id'], 'qty' => (float) $l['qty'], 'unit_price' => round((float) $l['unit_price'], 2), 'discount_pct' => (float) ($l['discount_pct'] ?? 0), 'excl' => round((float) $l['excl'], 2), 'vat' => round((float) $l['vat'], 2)], $sale['lines']);

        return $sale;
    }

    /** @return array{0:Carbon,1:bool} when it was sold, and whether the PC's clock had to be corrected */
    private function soldAt(array $sale): array
    {
        try {
            $at = is_string($sale['at'] ?? null) ? Carbon::parse($sale['at'])->setTimezone(config('app.timezone')) : null;
        } catch (Throwable) {
            $at = null;
        }

        return $at && $at->lte(now()->addMinutes(15)) && $at->gte(now()->subDays(90)) ? [$at, false] : [now(), true];
    }

    private function seller(Till $till, array $sale, User $sender): User
    {
        $user = is_numeric($sale['seller_id'] ?? null) ? User::find((int) $sale['seller_id']) : null;

        return $user && ($user->hasRole('Superuser') || $user->branches()->where('branches.id', $till->branch_id)->exists()) ? $user : $sender;
    }

    /** Highest discount on this part the cashier may give alone; null = needs a supervisor, so not offline. */
    private function discountAllowed(array $price, float $most, int $branch): ?float
    {
        if ($price['price'] === null || $price['price'] <= 0 || $this->rules->priceTooLow($price['price'], $price['cost'], $branch, $price['min_markup'])) {
            return null;
        }
        $markup = $this->rules->lowestMarkup($branch, $price['min_markup']);
        if ($markup === null || $price['cost'] <= 0) {
            return $most;
        }
        $lowest = $price['cost'] * (1 + $markup / 100);

        return (float) max(0, min($most, floor((1 - $lowest / $price['price']) * 100)));
    }

    private function prefix(Till $till): string
    {
        $series = NumberSequence::where('type', 'invoice')->where(fn ($q) => $q->where('branch_id', $till->branch_id)->orWhereNull('branch_id'))->orderByRaw('branch_id is null')->value('prefix');

        return ($series ?: 'INV')."-{$till->code}-";
    }
}
