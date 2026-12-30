<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceivedNote;
use App\Models\SupplierInvoice;
use App\Services\PricingService;
use App\Services\SettingsService;
use App\Services\SupplierInvoiceService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SupplierInvoiceController extends Controller
{
    use ListQuery;

    private function invoicesQuery(Request $request): Builder
    {
        return $this->listApply(
            SupplierInvoice::seen()->with('supplier:id,name', 'grn:id,grn_number')
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
            $request,
            [
                'searchable' => ['invoice_number', 'supplier_ref', 'dispute_reason', 'supplier.name', 'grn.grn_number'],
                'sortable' => [
                    'invoice_number' => 'invoice_number', 'supplier_ref' => 'supplier_ref',
                    'invoice_date' => 'invoice_date', 'due_date' => 'due_date',
                    'total' => 'total', 'status' => 'status',
                ],
                'dateColumn' => 'invoice_date',
                'defaultSort' => ['invoice_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered supplier-invoice list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->invoicesQuery($request), fn (SupplierInvoice $inv) => [
            $inv->invoice_number, $inv->supplier_ref, $inv->supplier?->name, $inv->grn?->grn_number,
            $inv->invoice_date?->toDateString(), $inv->due_date?->toDateString() ?? '—',
            ucwords(str_replace('_', ' ', $inv->status)),
            number_format((float) $inv->total, 2, '.', ''),
        ]);

        return ListExport::respond($request, 'supplier-invoices', 'Supplier Invoices',
            ['Invoice No', 'Supplier Ref', 'Supplier', 'Goods received', 'Invoice date', 'Due date', 'Status', 'Total'], $rows);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Purchasing/Invoices/Index', [
            'invoices' => $this->invoicesQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (SupplierInvoice $inv) => [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'supplier_ref' => $inv->supplier_ref,
                    'supplier_id' => $inv->supplier_id,
                    'supplier' => $inv->supplier?->name,
                    'grn_id' => $inv->grn_id,
                    'grn_number' => $inv->grn?->grn_number,
                    'invoice_date' => $inv->invoice_date->toDateString(),
                    'due_date' => $inv->due_date?->toDateString(),
                    'total' => (float) $inv->total,
                    'status' => $inv->status,
                    'dispute_reason' => $inv->dispute_reason,
                ]),
            'uninvoicedGrns' => GoodsReceivedNote::seen()->with('supplier:id,name')
                ->where('status', 'posted')
                ->whereDoesntHave('lines', fn ($q) => $q->whereRaw('1=0')) // keep all
                ->whereNotIn('id', SupplierInvoice::seen()->whereIn('status', ['matched', 'posted'])->pluck('grn_id'))
                ->latest('received_date')->limit(10)->get()
                ->map(fn ($g) => [
                    'id' => $g->id, 'grn_number' => $g->grn_number,
                    'supplier' => $g->supplier?->name, 'value' => $g->acceptedValue(),
                ]),
            'stats' => [
                'awaiting_capture' => (int) GoodsReceivedNote::seen()->where('status', 'posted')
                    ->whereNotIn('id', SupplierInvoice::seen()->whereIn('status', ['matched', 'posted'])->pluck('grn_id'))->count(),
                'disputed' => (int) SupplierInvoice::seen()->where('status', 'disputed')->count(),
                'posted_month' => round((float) SupplierInvoice::seen()->where('status', 'posted')
                    ->whereBetween('invoice_date', [now()->startOfMonth()->toDateString(), now()->toDateString()])->sum('total'), 2),
            ],
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    public function create(GoodsReceivedNote $grn, SettingsService $settings, SupplierInvoiceService $service): Response
    {
        $grn->load('supplier:id,name,payment_terms_days', 'purchaseOrder:id,po_number', 'lines.part:id,part_number');

        return Inertia::render('Purchasing/Invoices/Create', [
            'allowedDifference' => $service->allowedDifference($grn->acceptedValue()),
            'vatRate' => app(PricingService::class)->vatRate(),
            'grn' => [
                'id' => $grn->id,
                'grn_number' => $grn->grn_number,
                'po_id' => $grn->po_id,
                'po_number' => $grn->purchaseOrder?->po_number,
                'supplier_id' => $grn->supplier_id,
                'supplier' => $grn->supplier?->name,
                'supplier_terms_days' => (int) ($grn->supplier?->payment_terms_days ?? 0),
                'received_date' => $grn->received_date->toDateString(),
                'value' => $grn->acceptedValue(),
                'lines' => $grn->lines->map(fn ($l) => [
                    'part_id' => $l->part_id,
                    'part_number' => $l->part?->part_number,
                    'qty_received' => $l->accepted(),
                    'unit_cost' => (float) $l->unit_cost,
                    'line_total' => round($l->accepted() * (float) $l->unit_cost, 2),
                ]),
            ],
        ]);
    }

    public function store(Request $request, GoodsReceivedNote $grn, SupplierInvoiceService $service): RedirectResponse
    {
        $data = $request->validate([
            'supplier_ref' => ['required', 'string', 'max:100'],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'subtotal' => ['required', 'numeric', 'gt:0'],
            'vat_amount' => ['required', 'numeric', 'gte:0'],
        ]);

        $invoice = $service->capture(
            $grn,
            $data['supplier_ref'],
            $data['invoice_date'],
            (float) $data['subtotal'],
            (float) $data['vat_amount'],
            $request->user()->id,
        );

        return redirect()->route('purchasing.invoices.show', $invoice)->with(
            $invoice->status === 'posted' ? 'success' : 'warning',
            $invoice->status === 'posted'
                ? "Invoice {$invoice->supplier_ref} saved. It matches the goods received."
                : "Invoice {$invoice->supplier_ref} saved, but it does not match. {$invoice->dispute_reason}"
        );
    }

    public function show(SupplierInvoice $supplierInvoice): Response
    {
        $supplierInvoice->load([
            'supplier:id,name,payment_terms_days', 'glJournal:id,journal_number',
            'grn:id,grn_number,po_id,branch_id,received_date,status',
            'grn.purchaseOrder:id,po_number,status', 'grn.branch:id,name',
            'grn.lines.part:id,part_number,description',
            'allocations.payment:id,payment_number,payment_date,method,amount,reference',
        ]);

        $grn = $supplierInvoice->grn;
        $paid = $supplierInvoice->paidAmount();

        return Inertia::render('Purchasing/Invoices/Show', [
            'invoice' => [
                'id' => $supplierInvoice->id,
                'invoice_number' => $supplierInvoice->invoice_number,
                'supplier_ref' => $supplierInvoice->supplier_ref,
                'status' => $supplierInvoice->status,
                'dispute_reason' => $supplierInvoice->dispute_reason,
                'invoice_date' => $supplierInvoice->invoice_date->toDateString(),
                'due_date' => $supplierInvoice->due_date?->toDateString(),
                'posted_at' => $supplierInvoice->posted_at?->toDateTimeString(),
                'subtotal' => (float) $supplierInvoice->subtotal,
                'vat_amount' => (float) $supplierInvoice->vat_amount,
                'total' => (float) $supplierInvoice->total,
                'paid' => $paid,
                'outstanding' => round((float) $supplierInvoice->total - $paid, 2),
                'supplier_id' => $supplierInvoice->supplier_id,
                'supplier' => $supplierInvoice->supplier?->name,
                'gl_journal_id' => $supplierInvoice->gl_journal_id,
                'journal_number' => $supplierInvoice->glJournal?->journal_number,
                'grn_id' => $supplierInvoice->grn_id,
                'grn_number' => $grn?->grn_number,
                'grn_received_date' => $grn?->received_date?->toDateString(),
                'grn_value' => $grn?->acceptedValue() ?? 0.0,
                'po_id' => $grn?->po_id,
                'po_number' => $grn?->purchaseOrder?->po_number,
                'branch_id' => $grn?->branch_id,
                'branch' => $grn?->branch?->name,
                'lines' => ($grn?->lines ?? collect())->map(fn ($l) => [
                    'id' => $l->id,
                    'part_id' => $l->part_id,
                    'part_number' => $l->part?->part_number,
                    'description' => $l->part?->description,
                    'qty_received' => $l->accepted(),
                    'unit_cost' => (float) $l->unit_cost,
                    'line_total' => round($l->accepted() * (float) $l->unit_cost, 2),
                ]),
                'payments' => $supplierInvoice->allocations
                    ->filter(fn ($a) => $a->payment !== null)
                    ->map(fn ($a) => [
                        'id' => $a->payment->id,
                        'payment_number' => $a->payment->payment_number,
                        'payment_date' => $a->payment->payment_date->toDateString(),
                        'method' => $a->payment->method,
                        'reference' => $a->payment->reference,
                        'allocated' => (float) $a->amount,
                    ])->values(),
            ],
        ]);
    }

    /** Resolve a dispute by posting anyway (after buyer approval). */
    public function post(Request $request, SupplierInvoice $invoice, SupplierInvoiceService $service): RedirectResponse
    {
        abort_unless($invoice->status === 'disputed', 422);

        $service->post($invoice, $request->user()->id);

        return back()->with('success', "Invoice {$invoice->supplier_ref} accepted.");
    }
}
