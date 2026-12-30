<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\DomainException;
use App\Exceptions\ShiftException;
use App\Exceptions\UnpricedPartException;
use App\Fiscal\FiscalState;
use App\Http\Controllers\Concerns\SellsKits;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Kit;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Services\AuditLogService;
use App\Services\BranchContext;
use App\Services\BusinessRules;
use App\Services\CarNumbers;
use App\Services\FeatureService;
use App\Services\KitService;
use App\Services\PayWayService;
use App\Services\PosTerminalService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\SettingsService;
use App\Services\SupervisorApprovalService;
use App\Services\TillShiftService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Counter sales (Module 2.1). The keyboard-first till: scan → cart → tender.
 * All posting flows through SalesPostingService; this controller only shapes
 * HTTP and resolves authoritative prices server-side.
 */
class PointOfSaleController extends Controller
{
    use SellsKits;

    public function create(Request $request, SettingsService $settings, PosTerminalService $till): Response
    {
        $branch = $this->activeBranch($request);

        return Inertia::render('Sales/Pos/Terminal', [
            'branch' => $branch->only(['id', 'name']),
            'walkIn' => Customer::walkIn()->only(['id', 'name', 'customer_number']),
            'maxDiscount' => (float) $settings->get('sales.max_discount_without_approval', $branch->id),
            'defaultPaymentMethod' => (string) $settings->get('sales.default_payment_method', $branch->id),
            'vatRate' => app(PricingService::class)->vatRate(),
            'allowNegative' => (bool) $settings->get('inventory.allow_negative_stock', $branch->id),
            'topSellers' => $till->topSellers($branch),
            'categories' => $till->categories(),
            'filterChoices' => $till->filterChoices($branch),
            'today' => $till->todayFor($request->user()->id, $branch),
            'openKit' => $request->integer('kit') ? Kit::at($branch->id)->find($request->integer('kit'), ['id', 'name']) : null, // from Find parts for a car
            'fiscalState' => app(FiscalState::class)->onTill($branch->id),
            'completedSale' => $request->session()->get('pos_sale'),
            'shift' => $this->shift($request, $branch),
        ]);
    }

    /**
     * Scan/search/browse → price, availability, bin and supersession at the
     * active branch. exact=1: a scanned barcode / typed part number followed by
     * Enter — one hit on part number or either barcode, no fuzzy matching.
     */
    public function partLookup(Request $request, PosTerminalService $till): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $categoryId = $request->integer('category_id') ?: null;
        $filters = array_filter($request->only('make_id', 'model_id', 'year', 'engine', 'brand_id', 'supplier_id', 'bin_id', 'in_stock'), fn ($v) => is_string($v) && $v !== '' && $v !== '0');
        if (mb_strlen($q) < 2 && ! $categoryId && $filters === []) {
            return response()->json(['parts' => []]);
        }
        $customer = $request->integer('customer_id') ? Customer::find($request->integer('customer_id')) : null;

        $branch = $this->activeBranch($request);

        $read = $q !== '' ? app(CarNumbers::class)->read($q) : null;

        return response()->json([
            'parts' => $till->lookup($branch, $customer, $q, $request->boolean('exact'), $categoryId, $categoryId || $filters ? 40 : 20, $read, $filters),
            'read' => $read['found'] ?? null, // a VIN, number plate or engine number, and what we made of it
            'kits' => $q !== '' && ! $request->boolean('exact') && app(FeatureService::class)->enabled('sales.kits', $branch)
                ? app(KitService::class)->cards(Kit::at($branch->id)->search($q)->orderBy('name')->limit(5)->get(), $branch->id, $customer) : [],
        ]);
    }

    /** Customer search for account/named sales. */
    public function customerLookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['customers' => []]);
        }

        $customers = Customer::active()
            ->where(fn ($x) => $x->where('name', 'like', "%{$q}%")
                ->orWhere('customer_number', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%"))
            ->orderBy('name')->limit(8)->pluck('id'); // from the index alone
        $customers = Customer::whereIn('id', $customers)->orderBy('name')->get()->map(fn (Customer $c) => $c->forPicker());

        return response()->json(['customers' => $customers]);
    }

    public function store(Request $request, SalesPostingService $sales, PricingService $pricing, SettingsService $settings, PosTerminalService $till): RedirectResponse
    {
        $data = $request->validate($this->kitRules() + [
            'customer_id' => ['required', 'exists:customers,id'],
            'lines' => ['nullable', 'required_without:kits', 'array'],
            'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.old_unit_in' => ['nullable', 'boolean'],
            'lines.*.manual_price' => ['nullable', 'numeric', 'gt:0'],
            'payments' => ['required', 'array', 'min:1'],
            ...PayWayService::rules(),
            'sale_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{16,40}$/'],
            'supervisor_username' => ['nullable', 'string', 'max:150'],
            'supervisor_password' => ['nullable', 'string', 'max:200'],
        ]);

        // The till did not hear the answer the first time and asks again: same sale, same invoice.
        if (($key = $data['sale_key'] ?? null) && $done = SalesDocument::where('sale_key', $key)->first()) {
            if (abs((float) $done->total_incl - array_sum(array_column($data['payments'], 'amount'))) > 0.009) {
                return back()->withErrors(['sale' => "This sale was already saved as {$done->document_number}. Press Clear sale, then sell only what is new."]);
            }

            return redirect()->route('sales.pos')->with('pos_sale', $till->completedSummary($done));
        }

        $data['lines'] ??= [];
        $branch = $this->activeBranch($request);
        try {
            app(TillShiftService::class)->mustBeOpen($request->user()->id, $branch->id);
        } catch (ShiftException $e) {
            return back()->withErrors(['sale' => $e->userMessage()]);
        }
        $customer = Customer::findOrFail($data['customer_id']);
        $maxDiscount = (float) $settings->get('sales.max_discount_without_approval', $branch->id);

        // Over-limit discounts need a supervisor's own credentials (2.1 rule 3) —
        // verified server-side, recorded on the invoice and in the audit log.
        $overLimit = array_values(array_filter($data['lines'], fn ($l) => (float) ($l['discount_pct'] ?? 0) > $maxDiscount));
        $approver = null;
        $given = ($data['supervisor_username'] ?? null) !== null;
        if ($overLimit !== []) {
            try {
                $approver = app(SupervisorApprovalService::class)->approve(
                    $data['supervisor_username'] ?? null,
                    $data['supervisor_password'] ?? null,
                    'sales.pos.approve-discount',
                    'sales.discount_override',
                    ['max_discount_pct' => $maxDiscount, 'customer_id' => $customer->id,
                        'lines' => array_map(fn ($l) => ['part_id' => $l['part_id'], 'qty' => $l['qty'], 'discount_pct' => $l['discount_pct']], $overLimit)],
                    $request->user()->id,
                    'discount', (float) max(array_column($overLimit, 'discount_pct')), $branch->id, "Discount for {$customer->name}",
                );
            } catch (DomainException $e) {
                return back()->withErrors(['discount' => $e->userMessage()]);
            }
        }

        // Resolve authoritative prices server-side. A part with no price on any
        // applicable list may be sold at a price the cashier enters at the till
        // (2.1) — never below cost, and recorded as a manual price.
        $lines = [];
        $manualPrices = [];
        foreach ($data['lines'] as $line) {
            $discount = (float) ($line['discount_pct'] ?? 0);
            $partId = (int) $line['part_id'];

            try {
                // Branch-aware so the cost-plus auto price uses this till's cost.
                $unitPrice = $pricing->priceFor($partId, $customer, $branch->id);
            } catch (UnpricedPartException $e) {
                $manual = (float) ($line['manual_price'] ?? 0);
                $part = Part::find($partId);
                if ($manual <= 0) {
                    return back()->withErrors(['lines' => "{$part?->part_number} has no selling price — enter a price at the till before charging."]);
                }
                $floor = $pricing->costFor($partId, $branch->id);
                if ($floor > 0 && $manual < $floor - 0.004) {
                    return back()->withErrors(['lines' => $request->user()->mayUse('see.cost')
                        ? sprintf('%s: R%s is below cost R%s — enter a price at or above cost.', $part?->part_number, number_format($manual, 2), number_format($floor, 2))
                        : "{$part?->part_number}: this price is too low. Enter a higher price."]);
                }
                $unitPrice = round($manual, 2);
                $manualPrices[] = ['part' => $part?->part_number, 'price' => $unitPrice, 'cost' => $floor];
            } catch (DomainException $e) {
                return back()->withErrors(['lines' => $e->userMessage()]);
            }

            $lines[] = [
                'part_id' => $partId,
                'qty' => (float) $line['qty'],
                'unit_price' => $unitPrice,
                'discount_pct' => $discount,
                'old_unit_in' => (bool) ($line['old_unit_in'] ?? false),
            ];
        }
        try {
            $kits = $this->kitLines($data, $branch->id, $customer);
        } catch (DomainException $e) {
            return back()->withErrors(['lines' => $e->userMessage()]);
        }

        // The owner's lowest price: a supervisor may still say yes with their own login.
        $rules = app(BusinessRules::class);
        $known = $pricing->many(array_column($lines, 'part_id'), $customer, $branch->id);
        $low = array_values(array_filter($lines, fn ($l) => $rules->priceTooLow($l['unit_price'] * (1 - $l['discount_pct'] / 100), $known[$l['part_id']]['cost'], $branch, $known[$l['part_id']]['min_markup'])));
        $under = (float) collect($low)->max(fn ($l) => $rules->pointsUnder($l['unit_price'] * (1 - $l['discount_pct'] / 100), $known[$l['part_id']]['cost'], $branch, $known[$l['part_id']]['min_markup']));
        // A kit is judged as a whole: one part in it may be cheap when the kit is not.
        foreach (collect($kits)->groupBy('kit_ref') as $kit) {
            if ($rules->priceTooLow($kit->sum('fixed.excl'), $kit->sum('cost'), $branch)) {
                $low[] = ['part_id' => $kit[0]['part_id']];
                $under = max($under, $rules->pointsUnder($kit->sum('fixed.excl'), $kit->sum('cost'), $branch));
            }
        }
        $lines = $this->withDeposits([...$lines, ...$kits]);
        if ($low !== [] && ! $approver && ! $rules->passes($request->user(), 'low_price', $under, $branch)) {
            $names = Part::whereIn('id', array_column($low, 'part_id'))->pluck('part_number')->join(', ');
            if (! $given) {
                return back()->withErrors(['approval' => "{$names}: the price is lower than your shop allows. A supervisor must approve it."]);
            }
            try {
                $approver = app(SupervisorApprovalService::class)->approve($data['supervisor_username'], $data['supervisor_password'] ?? null,
                    'sales.pos.approve-discount', 'sales.low_price', ['parts' => $names, 'customer_id' => $customer->id], $request->user()->id,
                    'low_price', $under, $branch->id, "Price under the lowest: {$names}");
            } catch (DomainException $e) {
                return back()->withErrors(['approval' => $e->userMessage()]);
            }
        }

        try {
            $invoice = $sales->postInvoice($customer, $branch->id, $lines, $data['payments'], $request->user()->id, null,
                array_filter(['discount_approved_by' => $approver?->id, 'sale_key' => $key]));
        } catch (UniqueConstraintViolationException $e) {
            // Two presses at the same moment: the other one made it.
            return redirect()->route('sales.pos')->with('pos_sale', $till->completedSummary(SalesDocument::where('sale_key', $key)->first() ?? throw $e));
        } catch (DomainException $e) {
            return back()->withErrors(['sale' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sale' => $e->getMessage()]);
        }

        // A manually-entered price on an unpriced part is recorded against the
        // invoice so it can be reviewed and the part priced properly later.
        if ($manualPrices !== []) {
            app(AuditLogService::class)->record('sales.pos.manual_price', $invoice,
                after: ['lines' => $manualPrices], note: 'Price(s) entered at the till for unpriced part(s)',
                userId: $request->user()->id, branchId: $branch->id);
        }

        // Straight back to the till, ready for the next customer — the
        // completion screen offers the receipt, the A4 invoice and the change due.
        return redirect()->route('sales.pos')->with('pos_sale', $till->completedSummary($invoice));
    }

    /**
     * Pre-check a supervisor's credentials from the tender dialog so the cashier
     * gets an immediate answer; the sale POST verifies again before posting.
     */
    public function approveDiscount(Request $request, SupervisorApprovalService $approvals): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        try {
            $approver = $approvals->verify($data['username'], $data['password'], 'sales.pos.approve-discount', $request->user()->id,
                isset($data['discount']) ? 'discount' : null, (float) ($data['discount'] ?? 0), app(BranchContext::class)->current()->id);
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'message' => $e->userMessage()], 422);
        }

        return response()->json(['ok' => true, 'approver' => $approver->name]);
    }

    /** Null: this branch does not work with shifts. */
    private function shift(Request $request, Branch $branch): ?array
    {
        $shifts = app(TillShiftService::class);
        if (! $shifts->used($branch->id)) {
            return null;
        }
        $open = $shifts->open($request->user()->id, $branch->id);

        return $open ? ['open' => $open->opened_at->toIso8601String()] : ['open' => null, 'tills' => $shifts->toCount(), 'lastLeft' => $shifts->lastLeft($branch->id)];
    }

    private function activeBranch(Request $request): Branch
    {
        // The till trades on the main branch until per-user active-branch
        // switching lands (tracked in docs/tasks/05-customers.md).
        return app(BranchContext::class)->current();
    }
}
