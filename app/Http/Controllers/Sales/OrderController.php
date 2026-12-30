<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Concerns\SellsKits;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PortalUser;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\PayWayService;
use App\Services\PosTerminalService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\SalesQuoteService;
use App\Services\SettingsService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class OrderController extends Controller
{
    use ListQuery, SellsKits;

    private function ordersQuery(Request $request): Builder
    {
        return $this->listApply(
            SalesDocument::seen()
                ->where('document_type', 'order')
                ->with('customer:id,name')
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
            $request,
            [
                'searchable' => ['document_number', 'notes', 'customer.name'],
                'sortable' => [
                    'document_number' => 'document_number', 'document_date' => 'document_date',
                    'total_incl' => 'total_incl', 'status' => 'status',
                ],
                'dateColumn' => 'document_date',
                'defaultSort' => ['document_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered order list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->ordersQuery($request), fn (SalesDocument $d) => [
            $d->document_number, $d->customer?->name, $d->document_date?->toDateString(),
            ucwords(str_replace('_', ' ', $d->status)),
            number_format((float) $d->total_incl, 2, '.', ''),
        ]);

        return ListExport::respond($request, 'sales-orders', 'Customer orders',
            ['Order No', 'Customer', 'Ordered', 'Status', 'Total'], $rows);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Sales/Orders/Index', [
            'orders' => $this->ordersQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (SalesDocument $d) => [
                    'id' => $d->id,
                    'document_number' => $d->document_number,
                    'customer' => $d->customer?->name,
                    'customer_id' => $d->customer_id,
                    'document_date' => $d->document_date->toDateString(),
                    'total_incl' => (float) $d->total_incl,
                    'status' => $d->status,
                ]),
            'stats' => $this->stats(),
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    /** Phone/counter order capture — the same line builder as a quotation. */
    public function create(Request $request, SettingsService $settings): Response
    {
        // From the till: a part that is not on the shelf, for this customer.
        $customer = $request->integer('customer_id') ? Customer::find($request->integer('customer_id')) : null;
        $part = $request->filled('part') ? app(PosTerminalService::class)->lookup(app(BranchContext::class)->current(), $customer, (string) $request->query('part'), true)->first() : null;

        return Inertia::render('Sales/Orders/Create', [
            'walkIn' => Customer::walkIn()->only(['id', 'name', 'customer_number']),
            'vatRate' => app(PricingService::class)->vatRate(),
            'prefill' => $part || $customer ? ['part' => $part, 'customer' => $customer?->forPicker()] : null,
            'depositPct' => app(FeatureService::class)->enabled('sales.special_orders') ? (float) $settings->get('sales.special_order_deposit_pct', app(BranchContext::class)->current()->id) : null,
        ]);
    }

    public function store(Request $request, SalesQuoteService $quotes): RedirectResponse
    {
        $data = $request->validate($this->kitRules() + [
            'customer_id' => ['required', 'exists:customers,id'],
            'lines' => ['nullable', 'required_without:kits', 'array'],
            'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $branch = app(BranchContext::class)->current();
        $customer = Customer::findOrFail($data['customer_id']);

        try {
            $order = $quotes->createOrder($customer, $branch->id, $this->withDeposits([...($data['lines'] ?? []), ...$this->kitLines($data, $branch->id, $customer)]), $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['lines' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['lines' => $e->getMessage()]);
        }

        return redirect()->route('sales.orders.show', $order)
            ->with('success', "Order {$order->document_number} created and stock reserved.");
    }

    public function show(SalesDocument $order): Response
    {
        abort_unless($order->document_type === 'order', 404);
        $order->load('customer:id,name,customer_number,is_walk_in,credit_limit,on_hold', 'branch:id,name', 'lines.part:id,part_number',
            'parent:id,document_number,document_type', 'children:id,document_number,document_type,parent_id');

        // Picking context: where each reserved line lives and what's free on the shelf.
        $levels = StockLevel::with('binLocation:id,code')
            ->where('branch_id', $order->branch_id)
            ->whereIn('part_id', $order->lines->pluck('part_id'))
            ->get()->keyBy('part_id');

        $customer = $order->customer;

        return Inertia::render('Sales/Orders/Show', [
            'order' => [
                'id' => $order->id,
                'document_number' => $order->document_number,
                'status' => $order->status,
                'customer' => $customer ? [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'customer_number' => $customer->customer_number,
                    'is_walk_in' => $customer->is_walk_in,
                    'on_hold' => $customer->on_hold,
                    'ar_balance' => $customer->arBalance(),
                    'available_credit' => round((float) $customer->credit_limit - $customer->arBalance(), 2),
                ] : null,
                'online_by' => $order->from_portal ? (PortalUser::whereKey($order->portal_user_id)->value('name') ?? 'the customer') : null, 'order_number' => $order->order_number, 'notes' => $order->notes, 'reason' => $order->reason,
                'document_date' => $order->document_date->toDateString(),
                'branch' => $order->branch?->only(['id', 'name']),
                'from_quote' => $order->parent?->document_type === 'quotation' ? $order->parent->only(['id', 'document_number']) : null,
                'invoice' => $order->children->firstWhere('document_type', 'invoice')?->only(['id', 'document_number']),
                'subtotal_excl' => (float) $order->subtotal_excl,
                'vat_amount' => (float) $order->vat_amount,
                'deposits_total' => (float) $order->deposits_total,
                'total_incl' => (float) $order->total_incl,
                'is_fulfillable' => $order->status === 'confirmed' && $order->lines->every(fn ($l) => (float) $l->qty_waiting <= 0),
                'special' => $order->special ? ['id' => $order->special->id, 'deposit' => (float) $order->special->deposit, 'deposit_state' => $order->special->deposit_state, 'status' => $order->special->status] : null,
                'lines' => $order->lines->map(function ($l) use ($levels) {
                    $level = $levels->get($l->part_id);

                    return [
                        'part_id' => $l->part_id,
                        'part_number' => $l->part?->part_number,
                        'description' => $l->description,
                        'qty' => (float) $l->qty,
                        'unit_price' => (float) $l->unit_price,
                        'discount_pct' => (float) $l->discount_pct,
                        'line_total_incl' => (float) $l->line_total_incl,
                    'kit_ref' => $l->kit_ref, 'kit_name' => $l->kit_name, 'deposit_unit' => (float) $l->deposit_unit, 'waiting' => (float) $l->qty_waiting,
                        'bin' => $level?->binLocation?->code,
                        'on_hand' => (float) ($level->qty_on_hand ?? 0),
                    ];
                }),
            ],
        ]);
    }

    /** Header strip: work waiting on the counter. */
    private function stats(): array
    {
        $open = SalesDocument::seen()->where('document_type', 'order')->where('status', 'confirmed');

        return [
            'awaiting' => (int) $open->clone()->count(),
            'awaiting_value' => round((float) $open->clone()->sum('total_incl'), 2),
            'invoiced_today' => (int) SalesDocument::seen()->where('document_type', 'order')
                ->where('status', 'invoiced')->onDay('updated_at', now()->toDateString())->count(),
        ];
    }

    /** Fulfil the order → post the tax invoice, releasing reservations. */
    public function fulfil(Request $request, SalesDocument $order, SalesPostingService $sales): RedirectResponse
    {
        abort_unless($order->document_type === 'order', 404);

        if ($order->status !== 'confirmed') {
            return back()->withErrors(['fulfil' => "Order {$order->document_number} is {$order->status}."]);
        }

        $data = $request->validate([
            'payments' => ['present', 'array'], // nothing left to pay when the deposit covered it
            ...PayWayService::rules(),
        ]);

        try {
            $invoice = $sales->invoiceOrder($order, $data['payments'], $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['fulfil' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['fulfil' => $e->getMessage()]);
        }

        return redirect()->route('sales.invoices.show', $invoice)
            ->with('success', "Paid. Invoice {$invoice->document_number} is ready to print.");
    }

    public function cancel(Request $request, SalesDocument $order, SalesQuoteService $quotes): RedirectResponse
    {
        abort_unless($order->document_type === 'order', 404);

        try {
            $quotes->cancelOrder($order, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }

        return back()->with('success', "Order {$order->document_number} cancelled and reservations released.");
    }
}
