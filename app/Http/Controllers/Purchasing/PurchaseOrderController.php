<?php

namespace App\Http\Controllers\Purchasing;

use App\Services\DocumentPaper;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPriceListItem;
use App\Services\BranchContext;
use App\Services\BusinessRules;
use App\Services\DocumentPdfService;
use App\Services\NumberSequenceService;
use App\Services\PlaceOrder;
use App\Services\ReorderService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PurchaseOrderController extends Controller
{
    private const ONLY_FROM_REQUESTS = 'Orders are made only from a requisition, a job, a customer order or a part that runs low. Write a requisition first, or order from this list.';

    use ListQuery;

    private function ordersQuery(Request $request): Builder
    {
        return $this->listApply(
            PurchaseOrder::seen()->with('supplier:id,name', 'branch:id,name')
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
            $request,
            [
                'searchable' => ['po_number', 'supplier_ref', 'notes', 'supplier.name'],
                'sortable' => [
                    'po_number' => 'po_number', 'order_date' => 'order_date',
                    'expected_date' => 'expected_date', 'status' => 'status', 'total' => 'total',
                ],
                'dateColumn' => 'order_date',
                'defaultSort' => ['order_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered order list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->ordersQuery($request), fn (PurchaseOrder $po) => [
            $po->po_number, $po->supplier?->name, $po->branch?->name,
            $po->order_date?->toDateString(), $po->expected_date?->toDateString() ?? '—',
            ucwords(str_replace('_', ' ', $po->status)),
            number_format((float) $po->total, 2, '.', ''),
        ]);

        return ListExport::respond($request, 'purchase-orders', 'Orders to suppliers',
            ['Order no', 'Supplier', 'Branch', 'Ordered', 'Expected', 'Status', 'Total'], $rows);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Purchasing/Orders/Index', [
            'orders' => $this->ordersQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (PurchaseOrder $po) => [
                    'id' => $po->id,
                    'po_number' => $po->po_number,
                    'supplier_id' => $po->supplier_id,
                    'supplier' => $po->supplier?->name,
                    'branch_id' => $po->branch_id,
                    'branch' => $po->branch?->name,
                    'status' => $po->status,
                    'order_date' => $po->order_date->toDateString(),
                    'expected_date' => $po->expected_date?->toDateString(),
                    'is_overdue' => $po->isReceivable()
                        && $po->expected_date !== null
                        && $po->expected_date->isPast(),
                    'total' => (float) $po->total,
                ]),
            'stats' => [
                'open' => (int) PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])->count(),
                'open_value' => round((float) PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])->sum('total'), 2),
                'overdue' => (int) PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])
                    ->whereNotNull('expected_date')->where('expected_date', '<', now()->toDateString())->count(),
                'drafts' => (int) PurchaseOrder::seen()->where('status', 'draft')->count(),
            ],
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->onlyFromRequests(app(BranchContext::class)->current()->id)) {
            return redirect()->route('inventory.reorder.index')->with('warning', self::ONLY_FROM_REQUESTS);
        }

        return Inertia::render('Purchasing/Orders/Create', [
            'suppliers' => Supplier::active()->orderBy('name')->get(['id', 'name', 'lead_time_days']),
            'branches' => app(BranchContext::class)->choices(),
            'preselectedSupplierId' => $request->integer('supplier_id') ?: null,
        ]);
    }

    /** The owner's rule: no order that nobody asked for (product/18 §18.7). */
    private function onlyFromRequests(int $branch): bool
    {
        return app(BusinessRules::class)->isOn('orders_from_request', $branch);
    }

    /** Part search for PO lines — supplier price-list cost, plus stock/bin at a branch when given. */
    public function partLookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $supplierId = $request->integer('supplier_id') ?: null;
        $branchId = $request->integer('branch_id') ?: app(BranchContext::class)->currentOrNull()?->id;

        if (mb_strlen($q) < 2) {
            return response()->json(['parts' => []]);
        }

        $found = Part::search($q)->active()->with('stockLevels.binLocation')->limit(8)->get();
        $units = ReorderService::buyingUnits($found->pluck('id')->all());
        $parts = $found->map(function (Part $p) use ($supplierId, $branchId, $units) {
                $listCost = $supplierId
                    ? SupplierPriceListItem::where('part_id', $p->id)
                        ->whereHas('priceList', fn ($x) => $x->where('supplier_id', $supplierId)->where('status', 'active'))
                        ->value('cost_price')
                    : null;

                $level = $branchId ? $p->stockLevels->firstWhere('branch_id', $branchId) : null;

                return [
                    'id' => $p->id,
                    'part_number' => $p->part_number,
                    'description' => $p->description,
                    'suggested_cost' => $listCost !== null
                        ? (float) $listCost
                        : (float) ($p->stockLevels->first()?->average_cost ?? 0),
                    'cost_source' => $listCost !== null ? 'price list' : 'last cost',
                    'buy_unit' => $units->get($p->id)?->unit->name, 'buy_factor' => (float) ($units->get($p->id)?->factor ?? 1),
                    'on_hand' => $level ? (float) $level->qty_on_hand : null,
                    'bin' => $level?->binLocation?->code,
                    'bin_id' => $level?->bin_location_id,
                ];
            });

        return response()->json(['parts' => $parts]);
    }

    public function store(Request $request, NumberSequenceService $sequences, PlaceOrder $placing): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'branch_id' => ['required', 'exists:branches,id'],
            'expected_date' => ['nullable', 'date'],
            'supplier_ref' => ['nullable', 'string', 'max:100'],
            'as_draft' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'gte:0'],
            'lines.*.by_unit' => ['nullable', 'boolean'], // the quantity and the cost are for the drum, not the litre
        ]);
        if ($this->onlyFromRequests((int) $data['branch_id'])) {
            return back()->with('error', self::ONLY_FROM_REQUESTS);
        }

        $po = DB::transaction(function () use ($data, $request, $sequences) {
            $po = PurchaseOrder::create([
                'po_number' => $sequences->next('purchase_order', $data['branch_id']),
                'supplier_id' => $data['supplier_id'],
                'branch_id' => $data['branch_id'],
                'buyer_id' => $request->user()->id,
                'status' => 'draft',
                'order_date' => now()->toDateString(),
                'expected_date' => $data['expected_date'] ?? null,
                'supplier_ref' => $data['supplier_ref'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $units = ReorderService::buyingUnits(array_column($data['lines'], 'part_id'));
            $subtotal = 0.0;
            foreach ($data['lines'] as $line) {
                $unit = ($line['by_unit'] ?? false) ? $units->get((int) $line['part_id']) : null;
                $part = Part::findOrFail($line['part_id']);
                $lineTotal = round((float) $line['qty'] * (float) $line['unit_cost'], 2);
                $po->lines()->create([
                    'part_id' => $part->id,
                    'description' => $part->description,
                    'qty_ordered' => $line['qty'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $lineTotal,
                    'buy_unit' => $unit?->unit->name, 'buy_factor' => $unit?->factor ?? 1,
                ]);
                $subtotal += $lineTotal;
            }

            $po->update(['subtotal' => $subtotal, 'total' => $subtotal]);

            return $po;
        });
        if (! ($data['as_draft'] ?? true) && ! $placing->place($po, $request->user())) {
            return redirect()->route('purchasing.orders.show', $po)->with(...PlaceOrder::say(collect([$po])));
        }

        return redirect()->route('purchasing.orders.show', $po)
            ->with('success', $po->status === 'draft'
                ? "Order {$po->po_number} saved for later."
                : "Order {$po->po_number} saved. Print it and give it to the supplier.");
    }

    public function show(PurchaseOrder $order): Response
    {
        $order->load(['supplier:id,name,email,lead_time_days', 'branch:id,name',
            'buyer:id,name', 'lines.part:id,part_number', 'lines.customerLine.document:id,document_number', 'lines.jobPart.jobCard:id,job_number', 'lines.requisitionLine.requisition:id,number',
            'grns' => fn ($q) => $q->latest()->with([
                'glJournal:id,journal_number',
                'invoices' => fn ($i) => $i->latest('id')->with('allocations.payment:id,payment_number,payment_date,amount'),
            ]),
        ]);

        $invoices = $order->grns->flatMap(fn ($g) => $g->invoices);
        $payments = $invoices
            ->flatMap(fn ($inv) => $inv->allocations->map(fn ($a) => $a->payment))
            ->filter()->unique('id')->values();

        return Inertia::render('Purchasing/Orders/Show', [
            'order' => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'status' => $order->status,
                'supplier' => $order->supplier?->only(['id', 'name', 'email']),
                'branch_id' => $order->branch_id,
                'branch' => $order->branch?->name,
                'buyer_id' => $order->buyer_id,
                'buyer' => $order->buyer?->name,
                'order_date' => $order->order_date->toDateString(),
                'expected_date' => $order->expected_date?->toDateString(),
                'supplier_ref' => $order->supplier_ref,
                'notes' => $order->notes,
                'subtotal' => (float) $order->subtotal,
                'total' => (float) $order->total,
                'approval' => $order->status === 'draft' ? ApprovalRequest::whereMorphedTo('subject', $order)->latest('id')->first(['status', 'answer']) : null,
                'is_editable' => $order->isEditable(),
                'is_receivable' => $order->isReceivable(),
                'lines' => $order->lines->map(fn ($l) => [
                    'id' => $l->id,
                    'part_id' => $l->part_id,
                    'part_number' => $l->part?->part_number,
                    'description' => $l->description,
                    'qty_ordered' => (float) $l->qty_ordered,
                    'qty_received' => (float) $l->qty_received,
                    'qty_outstanding' => (float) $l->qty_ordered - (float) $l->qty_received,
                    'unit_cost' => (float) $l->unit_cost,
                    'line_total' => (float) $l->line_total,
                    'buy_unit' => $l->buy_unit, 'buy_factor' => (float) $l->buy_factor,
                    'for_customer' => $l->customerLine?->document ? ['order_id' => $l->customerLine->document_id, 'order' => $l->customerLine->document->document_number] : null,
                    'for_job' => $l->jobPart?->jobCard?->only('id', 'job_number'),
                    'for_requisition' => $l->requisitionLine?->requisition?->only('id', 'number'),
                ]),
                'grns' => $order->grns->map(fn ($g) => [
                    'id' => $g->id, 'grn_number' => $g->grn_number,
                    'received_date' => $g->received_date->toDateString(), 'status' => $g->status,
                    'gl_journal_id' => $g->gl_journal_id, 'journal_number' => $g->glJournal?->journal_number,
                    'invoiced' => $g->invoices->contains(fn ($inv) => in_array($inv->status, ['matched', 'posted'], true)),
                    'can_invoice' => $g->status === 'posted' && $g->invoices->isEmpty(),
                ]),
                'invoices' => $invoices->map(fn ($inv) => [
                    'id' => $inv->id, 'invoice_number' => $inv->invoice_number, 'supplier_ref' => $inv->supplier_ref,
                    'status' => $inv->status, 'total' => (float) $inv->total,
                ])->values(),
                'payments' => $payments->map(fn ($p) => [
                    'id' => $p->id, 'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date->toDateString(), 'amount' => (float) $p->amount,
                ]),
            ],
        ]);
    }

    public function transition(Request $request, PurchaseOrder $order, PlaceOrder $placing): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'in:submit,confirm,cancel,close']])['action'];

        $allowed = match ($action) {
            'submit' => $order->status === 'draft',
            'confirm' => $order->status === 'submitted',
            'cancel' => in_array($order->status, ['draft', 'submitted'], true),
            'close' => in_array($order->status, ['partial', 'received'], true),
        };

        if (! $allowed) {
            return back()->withErrors(['action' => "Cannot {$action} an order that is {$order->status}."]);
        }

        if ($action === 'submit' && ! $placing->place($order, $request->user())) {
            return back()->with(...PlaceOrder::say(collect([$order])));
        }
        $order->update(['status' => match ($action) {
            'submit' => 'submitted',
            'confirm' => 'confirmed',
            'cancel' => 'cancelled',
            'close' => 'closed',
        }]);

        return back()->with('success', "Order {$order->po_number} ".match ($action) {
            'submit' => 'placed. Print it and give it to the supplier.',
            'confirm' => 'confirmed by supplier.',
            'cancel' => 'cancelled.',
            'close' => 'closed. Nothing more is expected.',
        });
    }

    public function print(PurchaseOrder $order, DocumentPaper $paper): HttpResponse
    {
        return $paper->pdf('order', $order)->stream("{$order->po_number}.pdf");
    }
}
