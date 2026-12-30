<?php

namespace App\Http\Controllers\Purchasing;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\BinLocation;
use App\Models\GoodsReceivedNote;
use App\Models\GrnLine;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\SupplierInvoice;
use App\Services\AuditLogService;
use App\Services\GrnPostingService;
use App\Services\PricingService;
use App\Services\SettingsService;
use App\Services\SupervisorApprovalService;
use App\Services\SupplierInvoiceService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class GrnController extends Controller
{
    use ListQuery;

    /** Whoever may place supplier orders may also accept more than was ordered. */
    private const APPROVE_OVER = 'purchasing.orders.transition';

    private function grnsQuery(Request $request): Builder
    {
        return $this->listApply(
            GoodsReceivedNote::seen()->with('supplier:id,name', 'purchaseOrder:id,po_number', 'branch:id,name')
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
            $request,
            [
                'searchable' => ['grn_number', 'delivery_note_number', 'supplier.name', 'purchaseOrder.po_number'],
                'sortable' => [
                    'grn_number' => 'grn_number', 'received_date' => 'received_date',
                    'delivery_note_number' => 'delivery_note_number', 'status' => 'status',
                ],
                'dateColumn' => 'received_date',
                'defaultSort' => ['received_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered GRN list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->grnsQuery($request), fn (GoodsReceivedNote $g) => [
            $g->grn_number, $g->purchaseOrder?->po_number, $g->supplier?->name, $g->branch?->name,
            $g->received_date?->toDateString(), $g->delivery_note_number,
            ucwords(str_replace('_', ' ', $g->status)),
            number_format($g->acceptedValue(), 2, '.', ''),
        ]);

        return ListExport::respond($request, 'goods-received-notes', 'Goods received',
            ['Received no', 'Order no', 'Supplier', 'Branch', 'Received', 'Supplier DN', 'Status', 'Value'], $rows);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Purchasing/GRNs/Index', [
            'grns' => $this->grnsQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (GoodsReceivedNote $g) => [
                    'id' => $g->id,
                    'grn_number' => $g->grn_number,
                    'po_number' => $g->purchaseOrder?->po_number,
                    'po_id' => $g->po_id,
                    'supplier_id' => $g->supplier_id,
                    'supplier' => $g->supplier?->name,
                    'branch_id' => $g->branch_id,
                    'branch' => $g->branch?->name,
                    'received_date' => $g->received_date->toDateString(),
                    'status' => $g->status,
                    'value' => $g->acceptedValue(),
                ]),
            'awaiting' => PurchaseOrder::seen()->with('supplier:id,name')
                ->whereIn('status', ['submitted', 'confirmed', 'partial'])
                ->latest('order_date')->limit(10)->get()
                ->map(fn ($po) => [
                    'id' => $po->id, 'po_number' => $po->po_number,
                    'supplier' => $po->supplier?->name, 'status' => $po->status,
                    'expected_date' => $po->expected_date?->toDateString(),
                    'is_overdue' => $po->expected_date !== null && $po->expected_date->isPast(),
                ]),
            'stats' => [
                'awaiting' => (int) PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])->count(),
                'today_count' => (int) GoodsReceivedNote::seen()->onDay('received_date', now()->toDateString())->count(),
                'today_value' => round((float) GoodsReceivedNote::seen()->onDay('received_date', now()->toDateString())
                    ->get()->sum(fn ($g) => $g->acceptedValue()), 2),
            ],
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    public function create(Request $request, PurchaseOrder $order, SettingsService $settings): Response
    {
        abort_unless($order->isReceivable(), 422, 'This order cannot be received against.');

        $order->load('supplier:id,name', 'lines.part:id,part_number');

        // The part's primary bin at this branch pre-fills putaway — the
        // storeman only corrects the exceptions.
        $levels = StockLevel::where('branch_id', $order->branch_id)
            ->whereIn('part_id', $order->lines->pluck('part_id'))
            ->get()->keyBy('part_id');

        return Inertia::render('Purchasing/GRNs/Create', [
            'tolerancePct' => (float) $settings->get('purchasing.grn_over_receive_tolerance_pct'),
            'vatRate' => app(PricingService::class)->vatRate(),
            'canApproveOver' => $request->user()->mayUse(self::APPROVE_OVER),
            'canInvoice' => $request->user()->mayUse('purchasing.invoices.store'),
            'order' => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'supplier_id' => $order->supplier_id,
                'supplier' => $order->supplier?->name,
                'branch_id' => $order->branch_id,
                'lines' => $order->lines
                    ->filter(fn ($l) => (float) $l->qty_received < (float) $l->qty_ordered * 1.5)
                    ->values()
                    ->map(fn ($l) => [
                        'po_line_id' => $l->id,
                        'part_id' => $l->part_id,
                        'part_number' => $l->part?->part_number,
                        'description' => $l->description,
                        'qty_ordered' => (float) $l->qty_ordered,
                        'qty_already_received' => (float) $l->qty_received,
                        'qty_outstanding' => max(0, (float) $l->qty_ordered - (float) $l->qty_received),
                        'unit_cost' => (float) $l->unit_cost,
                        'buy_unit' => $l->buy_unit, 'buy_factor' => (float) $l->buy_factor,
                        'suggested_bin_id' => $levels->get($l->part_id)?->bin_location_id,
                    ]),
            ],
            'bins' => BinLocation::where('branch_id', $order->branch_id)
                ->where('is_active', true)->orderBy('code')->get(['id', 'code']),
        ]);
    }

    public function show(GoodsReceivedNote $grn): Response
    {
        $grn->load([
            'supplier:id,name', 'purchaseOrder:id,po_number,status', 'branch:id,name',
            'receivedBy:id,name', 'glJournal:id,journal_number',
            'lines.part:id,part_number,description', 'lines.bin:id,code', 'lines.poLine',
            'invoices' => fn ($q) => $q->latest('id')->with('allocations.payment:id,payment_number,payment_date,amount'),
        ]);

        $payments = $grn->invoices
            ->flatMap(fn (SupplierInvoice $inv) => $inv->allocations->map(fn ($a) => $a->payment))
            ->filter()->unique('id')->values();

        return Inertia::render('Purchasing/GRNs/Show', [
            'grn' => [
                'id' => $grn->id,
                'grn_number' => $grn->grn_number,
                'status' => $grn->status,
                'received_date' => $grn->received_date->toDateString(),
                'posted_at' => $grn->posted_at?->toDateTimeString(),
                'delivery_note_number' => $grn->delivery_note_number,
                'notes' => $grn->notes,
                'po_id' => $grn->po_id,
                'po_number' => $grn->purchaseOrder?->po_number,
                'po_status' => $grn->purchaseOrder?->status,
                'supplier_id' => $grn->supplier_id,
                'supplier' => $grn->supplier?->name,
                'branch_id' => $grn->branch_id,
                'branch' => $grn->branch?->name,
                'received_by_id' => $grn->received_by,
                'received_by' => $grn->receivedBy?->name,
                'gl_journal_id' => $grn->gl_journal_id,
                'journal_number' => $grn->glJournal?->journal_number,
                'accepted_value' => $grn->acceptedValue(),
                'lines' => $grn->lines->map(fn (GrnLine $l) => [
                    'id' => $l->id,
                    'part_id' => $l->part_id,
                    'part_number' => $l->part?->part_number,
                    'description' => $l->part?->description,
                    'qty_received' => (float) $l->qty_received,
                    'qty_rejected' => (float) $l->qty_rejected,
                    'qty_accepted' => $l->accepted(),
                    'rejection_reason' => $l->rejection_reason,
                    'unit_cost' => (float) $l->unit_cost,
                    'buy_unit' => $l->poLine?->buy_unit, 'buy_factor' => (float) ($l->poLine?->buy_factor ?? 1),
                    'line_total' => round($l->accepted() * (float) $l->unit_cost, 2),
                    'bin_id' => $l->bin_location_id,
                    'bin' => $l->bin?->code,
                ]),
                'invoices' => $grn->invoices->map(fn (SupplierInvoice $inv) => [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'supplier_ref' => $inv->supplier_ref,
                    'status' => $inv->status,
                    'invoice_date' => $inv->invoice_date->toDateString(),
                    'total' => (float) $inv->total,
                ]),
                'payments' => $payments->map(fn ($p) => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date->toDateString(),
                    'amount' => (float) $p->amount,
                ]),
                'can_invoice' => $grn->status === 'posted'
                    && ! $grn->invoices->contains(fn ($inv) => in_array($inv->status, ['matched', 'posted'], true)),
            ],
        ]);
    }

    /**
     * Receive in one step. More than ordered (beyond the tolerance) needs
     * someone with the authority: the user themselves, or a supervisor who
     * enters their own login. The supplier's invoice can be entered at the same
     * time; both are saved together or not at all.
     */
    public function store(
        Request $request,
        PurchaseOrder $order,
        GrnPostingService $service,
        SupplierInvoiceService $invoices,
        SupervisorApprovalService $approvals,
        AuditLogService $audit,
    ): RedirectResponse {
        $data = $request->validate([
            'delivery_note_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'over_receipt_approved' => ['sometimes', 'boolean'],
            'supervisor_username' => ['nullable', 'string', 'max:150'],
            'supervisor_password' => ['nullable', 'string', 'max:200'],
            'invoice' => ['nullable', 'array'],
            'invoice.supplier_ref' => ['required_with:invoice', 'string', 'max:100'],
            'invoice.invoice_date' => ['required_with:invoice', 'date', 'before_or_equal:today'],
            'invoice.subtotal' => ['required_with:invoice', 'numeric', 'gt:0'],
            'invoice.vat_amount' => ['required_with:invoice', 'numeric', 'gte:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.po_line_id' => ['required', 'integer'],
            'lines.*.qty_received' => ['required', 'numeric', 'gte:0'],
            'lines.*.qty_rejected' => ['nullable', 'numeric', 'gte:0'],
            'lines.*.rejection_reason' => ['nullable', 'string', 'max:255'],
            'lines.*.bin_location_id' => ['nullable', 'exists:bin_locations,id'],
        ]);

        $user = $request->user();
        $overApproved = false;
        if ($data['over_receipt_approved'] ?? false) {
            $details = ['order' => $order->po_number];
            try {
                if ($user->mayUse(self::APPROVE_OVER)) {
                    $audit->record('purchasing.over_receipt', $order, null, $details, "Approved by {$user->name}", $user->id);
                } else {
                    $approvals->approve($data['supervisor_username'] ?? null, $data['supervisor_password'] ?? null,
                        self::APPROVE_OVER, 'purchasing.over_receipt', $details, $user->id,
                        'over_receipt', 0, $order->branch_id, "More than ordered on {$order->po_number}");
                }
            } catch (DomainException $e) {
                return back()->withErrors(['supervisor' => $e->userMessage()]);
            }
            $overApproved = true;
        }

        $invoiceData = $data['invoice'] ?? null;
        abort_if($invoiceData && ! $user->mayUse('purchasing.invoices.store'), 403);

        try {
            [$grn, $invoice] = DB::transaction(function () use ($service, $invoices, $order, $data, $user, $overApproved, $invoiceData) {
                $grn = $service->receive($order, $data['lines'], $data['delivery_note_number'] ?? null,
                    $user->id, $overApproved, $data['notes'] ?? null);

                return [$grn, $invoiceData ? $invoices->capture($grn, $invoiceData['supplier_ref'], $invoiceData['invoice_date'],
                    (float) $invoiceData['subtotal'], (float) $invoiceData['vat_amount'], $user->id) : null];
            });
        } catch (DomainException $e) {
            return back()->withErrors(['lines' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['lines' => $e->getMessage()]);
        }

        $redirect = redirect()->route('purchasing.grns.show', $grn);
        if ($invoice?->status === 'disputed') {
            return $redirect->with('warning', "Goods received. The supplier's invoice does not match: {$invoice->dispute_reason}");
        }

        return $redirect->with('success', $invoice
            ? "Goods received and invoice {$invoice->supplier_ref} saved. Stock is up to date."
            : 'Goods received. Stock is up to date.');
    }
}
