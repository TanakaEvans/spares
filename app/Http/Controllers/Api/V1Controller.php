<?php

namespace App\Http\Controllers\Api;

use App\Connections\Shapes;
use App\Exceptions\ConnectionRefusedException;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Services\ArReceiptService;
use App\Services\CreditLimits;
use App\Services\NumberSequenceService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\SalesQuoteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Version 1 of what other programs can read and do (docs/operations/api.md). It decides nothing itself:
 * everything is written by the same services as from the screens, and our prices count.
 */
class V1Controller extends Controller
{
    private const MOST = 200;

    public function me(Request $request): JsonResponse
    {
        $key = $this->key($request);

        return $this->one(['name' => $key->name, 'may' => array_values(array_filter($key->scopes, $key->may(...))), 'calls_a_minute' => $key->per_minute, 'last_day' => $key->last_day?->toDateString(), 'branches' => Branch::whereIn('id', $key->branches())->orderBy('id')->get()->map(fn ($b) => ['code' => $b->code, 'name' => $b->name])]);
    }

    // ── Parts, stock and prices ──────────────────────────────────────────

    public function parts(Request $request): JsonResponse
    {
        return $this->list($request, Part::with('category:id,name', 'brand:id,name', 'unit:id,name')
            ->when($request->query('number'), fn ($q, $n) => $q->where('part_number', $n))->when($request->query('barcode'), fn ($q, $n) => $q->where(fn ($x) => $x->where('barcode_ean', $n)->orWhere('barcode_code128', $n)))
            ->when(trim((string) $request->query('search')), fn ($q, $words) => $q->search($words, ourCars: false)), Shapes::part(...));
    }

    public function part(int $id): JsonResponse
    {
        return $this->one(Shapes::part(Part::with('category', 'brand', 'unit')->findOrFail($id)));
    }

    public function stock(Request $request): JsonResponse
    {
        $q = StockLevel::with('part:id,part_number', 'branch:id,code')->whereIn('branch_id', $this->branches($request))->whereHas('part')
            ->when($request->query('part_id'), fn ($q, $id) => $q->where('part_id', (int) $id))->when($request->query('part_number'), fn ($q, $n) => $q->whereHas('part', fn ($p) => $p->where('part_number', $n)));

        return $this->list($request, $q, fn (StockLevel $l) => ['part_id' => $l->part_id, 'part_number' => $l->part->part_number, 'branch' => $l->branch?->code, 'on_hand' => (string) $l->qty_on_hand, 'kept_aside' => (string) $l->qty_reserved,
            'free' => Shapes::money((float) $l->qty_on_hand - (float) $l->qty_reserved), 'updated_at' => $l->updated_at?->toIso8601String()]);
    }

    /** What a customer would pay at a branch, worked out as the till does. */
    public function prices(Request $request, PricingService $pricing): JsonResponse
    {
        $request->validate(['customer_id' => ['nullable', 'integer'], 'part_ids' => ['nullable', 'string', 'max:2000', 'regex:/^\d+(,\d+)*$/']]);
        $branch = $this->branch($request);
        $customer = $request->query('customer_id') ? Customer::findOrFail((int) $request->query('customer_id')) : null;
        $page = $this->query($request, Part::where('is_active', true)->when($request->query('part_ids'), fn ($q, $ids) => $q->whereIn('id', explode(',', $ids))));
        $found = $pricing->many($page->pluck('id')->all(), $customer, $branch);

        return $this->paged($page, fn (Part $p) => ['part_id' => $p->id, 'part_number' => $p->part_number, 'price_before_vat' => Shapes::money($found[$p->id]['price']), 'vat_percent' => Shapes::money($pricing->rateFor($p->id)), 'from' => match ($found[$p->id]['source']) {
            'list' => 'price_list', 'none' => 'no_price', 'special' => 'special', default => 'cost_plus'
        }]);
    }

    public function setPrices(Request $request): JsonResponse
    {
        $data = $request->validate(['price_list' => ['nullable', 'string', 'exists:price_lists,name'], 'prices' => ['required', 'array', 'min:1', 'max:500'], 'prices.*.part_number' => ['required', 'string'], 'prices.*.price_before_vat' => ['required', 'numeric', 'gt:0', 'max:9999999999']]);
        $list = PriceList::when($data['price_list'] ?? null, fn ($q, $n) => $q->where('name', $n), fn ($q) => $q->where('is_default', true))->firstOrFail();
        $parts = Part::whereIn('part_number', array_column($data['prices'], 'part_number'))->pluck('id', 'part_number');
        $unknown = [];
        $done = 0;
        foreach ($data['prices'] as $row) {
            if (! $id = $parts[$row['part_number']] ?? null) {
                $unknown[] = $row['part_number'];

                continue;
            }
            PriceListItem::updateOrCreate(['price_list_id' => $list->id, 'part_id' => $id], ['price' => round((float) $row['price_before_vat'], 2)]);
            $done++;
        }

        return $this->one(['price_list' => $list->name, 'saved' => $done, 'unknown_parts' => $unknown]);
    }

    // ── Customers ────────────────────────────────────────────────────────

    public function customers(Request $request): JsonResponse
    {
        return $this->list($request, Customer::where('is_walk_in', false)->when($request->query('number'), fn ($q, $n) => $q->where('customer_number', $n))->when($request->query('email'), fn ($q, $e) => $q->where('email', $e)), Shapes::customer(...));
    }

    public function customer(int $id): JsonResponse
    {
        return $this->one(Shapes::customer(Customer::where('is_walk_in', false)->findOrFail($id)));
    }

    public function addCustomer(Request $request, NumberSequenceService $sequences, CreditLimits $limits): JsonResponse
    {
        $data = $this->customerData($request, true);
        $wanted = (float) ($data['credit_limit'] ?? 0);
        $customer = Customer::create(['customer_number' => $sequences->next('customer'), 'credit_limit' => $limits->now($wanted, 0, $request->user()), 'is_active' => true] + $data + ['payment_terms_days' => 0]);
        if ($waits = $limits->waits($wanted, 0, $request->user())) {
            $limits->ask($customer, $wanted, $request->user());
        }

        return $this->one(Shapes::customer($customer->fresh()) + ['credit_limit_waits' => $waits], 201);
    }

    public function changeCustomer(Request $request, int $id, CreditLimits $limits): JsonResponse
    {
        $customer = Customer::where('is_walk_in', false)->findOrFail($id);
        $data = $this->customerData($request, false);
        $waits = false;
        if (array_key_exists('credit_limit', $data)) {
            [$wanted, $old] = [(float) $data['credit_limit'], (float) $customer->credit_limit];
            $waits = $limits->waits($wanted, $old, $request->user());
            $data['credit_limit'] = $limits->now($wanted, $old, $request->user());
            $waits && $limits->ask($customer, $wanted, $request->user());
        }
        $customer->update($data);

        return $this->one(Shapes::customer($customer->fresh()) + ['credit_limit_waits' => $waits]);
    }

    // ── Orders, invoices and payments ────────────────────────────────────

    public function orders(Request $request): JsonResponse
    {
        return $this->documents($request, ['order']);
    }

    public function invoices(Request $request): JsonResponse
    {
        return $this->documents($request, ['invoice', 'credit_note']);
    }

    public function order(Request $request, int $id): JsonResponse
    {
        return $this->document($request, $id, ['order']);
    }

    public function invoice(Request $request, int $id): JsonResponse
    {
        return $this->document($request, $id, ['invoice', 'credit_note']);
    }

    public function addOrder(Request $request, SalesQuoteService $quotes): JsonResponse
    {
        [$customer, $branch, $lines, $data] = $this->sale($request);
        $order = $quotes->createOrder($customer, $branch, $lines, $request->user()->id);
        if (filled($data['order_number'] ?? null)) {
            $order->update(['order_number' => $data['order_number']]);
        }

        return $this->one(Shapes::document($order->fresh()), 201);
    }

    /** On account, unless `payments` says how it was paid. */
    public function addInvoice(Request $request, SalesPostingService $sales, PricingService $pricing): JsonResponse
    {
        [$customer, $branch, $lines, $data] = $this->sale($request, ['payments' => ['nullable', 'array', 'max:5'], 'payments.*.method' => ['required', 'in:account,card,eft'], 'payments.*.amount' => ['required', 'numeric', 'gt:0'], 'payments.*.reference' => ['nullable', 'string', 'max:100']]);
        if ($customer->needs_order_number && blank($data['order_number'] ?? null)) {
            throw new ConnectionRefusedException("{$customer->name} needs an order_number on every invoice.");
        }
        $sums = $pricing->settle(array_map(fn ($l) => $pricing->lineMaths($l), $lines));
        $total = round(array_sum(array_column($sums, 'line_total_excl')) + array_sum(array_column($sums, 'vat_amount')), 2);
        $invoice = $sales->postInvoice($customer, $branch, $lines, $data['payments'] ?? [['method' => 'account', 'amount' => $total]], $request->user()->id, null, array_filter(['order_number' => $data['order_number'] ?? null]));

        return $this->one(Shapes::document($invoice->fresh()), 201);
    }

    public function payments(Request $request): JsonResponse
    {
        return $this->list($request, CustomerReceipt::with('customer', 'branch', 'allocations')->whereIn('branch_id', $this->branches($request))->when($request->query('customer_id'), fn ($q, $id) => $q->where('customer_id', (int) $id)), Shapes::payment(...));
    }

    /** Without `invoices` the oldest are paid first, as on the screen. */
    public function addPayment(Request $request, ArReceiptService $receipts): JsonResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'integer'], 'branch' => ['nullable', 'string'], 'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'method' => ['required', 'in:card,eft'], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'reference' => ['nullable', 'string', 'max:100'],
            'invoices' => ['nullable', 'array', 'max:200'], 'invoices.*.invoice_id' => ['required', 'integer'], 'invoices.*.amount' => ['required', 'numeric', 'gt:0']]);
        $customer = Customer::where('is_walk_in', false)->findOrFail($data['customer_id']);
        $branch = $this->branch($request);
        $open = $receipts->openInvoices($customer, $this->branches($request));
        $pay = array_map(fn ($i) => ['document_id' => (int) $i['invoice_id'], 'amount' => (float) $i['amount']], $data['invoices'] ?? []);
        if ($wrong = array_diff(array_column($pay, 'document_id'), array_column($open, 'id'))) {
            throw new ConnectionRefusedException('Not an open invoice of this customer: '.implode(', ', $wrong).'.');
        }
        for ($left = (float) $data['amount'], $i = 0; $pay === [] || $i > 0; $i++) {
            if ($left < 0.005 || ! isset($open[$i])) {
                break;
            }
            $pay[] = ['document_id' => $open[$i]['id'], 'amount' => $now = round(min($left, $open[$i]['outstanding']), 2)];
            $left -= $now;
        }

        return $this->one(Shapes::payment($receipts->postReceipt($customer, $branch, $data['method'], round((float) $data['amount'], 2), $pay, $data['reference'] ?? null, $data['date'] ?? today()->toDateString(), $request->user()->id)->fresh()), 201);
    }

    // ── Shared ───────────────────────────────────────────────────────────

    /** @return array{0:Customer,1:int,2:list<array>,3:array} who, where, and the lines with our prices */
    private function sale(Request $request, array $more = []): array
    {
        $data = $request->validate($more + ['customer_id' => ['required', 'integer'], 'branch' => ['nullable', 'string'], 'order_number' => ['nullable', 'string', 'max:60'], 'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.part_id' => ['required_without:lines.*.part_number', 'integer'], 'lines.*.part_number' => ['required_without:lines.*.part_id', 'string'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999']]);
        $customer = Customer::where('is_walk_in', false)->where('is_active', true)->findOrFail($data['customer_id']);
        $branch = $this->branch($request);
        $lines = [];
        foreach ($data['lines'] as $l) {
            $part = Part::where('is_active', true)->where(fn ($q) => isset($l['part_id']) ? $q->whereKey($l['part_id']) : $q->where('part_number', $l['part_number']))->first() ?? throw new ConnectionRefusedException('We do not know part '.($l['part_number'] ?? $l['part_id']).'.', 'unknown_part');
            if ((float) $part->deposit_amount > 0) {
                throw new ConnectionRefusedException("{$part->part_number} has a deposit for the old unit. Sell it from the till.");
            }
            $lines[] = ['part_id' => $part->id, 'qty' => round((float) $l['quantity'], 2), 'unit_price' => app(PricingService::class)->priceFor($part, $customer, $branch), 'discount_pct' => 0];
        }

        return [$customer, $branch, $lines, $data];
    }

    private function customerData(Request $request, bool $new): array
    {
        $must = $new ? 'required' : 'sometimes';
        $data = $request->validate(['type' => [$must, 'in:individual,business,fleet,dealer'], 'name' => [$must, 'string', 'max:255'], 'trading_name' => ['nullable', 'string', 'max:255'], 'vat_number' => ['nullable', 'string', 'max:30'], 'tax_number' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:1000'], 'city' => ['nullable', 'string', 'max:100'], 'payment_terms_days' => ['sometimes', 'integer', 'between:0,365'], 'credit_limit' => ['sometimes', 'numeric', 'min:0', 'max:9999999999']]);
        if (array_key_exists('tax_number', $data)) {
            $data['tin'] = $data['tax_number'];
            unset($data['tax_number']);
        }

        return $data;
    }

    private function documents(Request $request, array $types): JsonResponse
    {
        return $this->list($request, SalesDocument::with('lines.part', 'customer', 'branch')->whereIn('document_type', $types)->whereIn('branch_id', $this->branches($request))
            ->when($request->query('customer_id'), fn ($q, $id) => $q->where('customer_id', (int) $id))->when($request->query('number'), fn ($q, $n) => $q->where('document_number', $n))
            ->when($request->query('from'), fn ($q, $d) => $q->fromDay('document_date', Carbon::parse($d)))->when($request->query('to'), fn ($q, $d) => $q->untilDay('document_date', Carbon::parse($d))), Shapes::document(...));
    }

    private function document(Request $request, int $id, array $types): JsonResponse
    {
        return $this->one(Shapes::document(SalesDocument::whereIn('document_type', $types)->whereIn('branch_id', $this->branches($request))->findOrFail($id)));
    }

    private function key(Request $request): ApiKey
    {
        return $request->attributes->get('api_key');
    }

    /** @return list<int> the branch that was asked for, or all that this key may see */
    private function branches(Request $request): array
    {
        return $request->input('branch') ? [$this->branch($request)] : $this->key($request)->branches();
    }

    private function branch(Request $request): int
    {
        $mine = $this->key($request)->branches();
        if (! $code = $request->input('branch')) {
            return $mine[0];
        }
        $id = is_string($code) ? Branch::whereIn('id', $mine)->where('code', $code)->value('id') : null;

        return $id ?? throw new ConnectionRefusedException('This key has no branch with that code.', 'unknown_branch');
    }

    private function list(Request $request, Builder $query, callable $shape): JsonResponse
    {
        return $this->paged($this->query($request, $query), $shape);
    }

    /** By id, so that a page never misses or repeats one while others are added. */
    private function query(Request $request, Builder $query)
    {
        $request->validate(['after' => ['nullable', 'integer', 'min:0'], 'limit' => ['nullable', 'integer', 'between:1,'.self::MOST], 'changed_since' => ['nullable', 'date'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $limit = (int) ($request->query('limit') ?: 50);

        return $query->when($request->query('changed_since'), fn ($q, $t) => $q->where('updated_at', '>=', Carbon::parse($t)->setTimezone(config('app.timezone'))))->when($request->query('after'), fn ($q, $id) => $q->where('id', '>', (int) $id))->orderBy('id')->limit($limit + 1)->get()->tap(fn ($found) => $request->attributes->set('limit', $limit));
    }

    private function paged($found, callable $shape): JsonResponse
    {
        $limit = request()->attributes->get('limit');
        $page = $found->take($limit);

        return response()->json(['data' => $page->map($shape)->values(), 'next_after' => $found->count() > $limit ? $page->last()->id : null]);
    }

    private function one(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }
}
