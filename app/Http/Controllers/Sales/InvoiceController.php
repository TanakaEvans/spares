<?php

namespace App\Http\Controllers\Sales;

use App\Services\BranchContext;
use App\Services\ArReceiptService;
use App\Services\DocumentPaper;
use App\Http\Controllers\Concerns\ListQuery;
use App\Fiscal\FiscalDocuments;
use App\Fiscal\FiscalPaper;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\GlJournal;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\Layby;
use App\Models\ReceiptAllocation;
use App\Models\SalesDocument;
use App\Services\DocumentPdfService;
use App\Services\FeatureService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InvoiceController extends Controller
{
    use ListQuery;

    private function invoicesQuery(Request $request): Builder
    {
        return $this->listApply(
            SalesDocument::seen()
                ->where('document_type', 'invoice')
                ->with('customer:id,name', 'branch:id,name', 'payments:id,document_id,method'),
            $request,
            [
                'searchable' => ['document_number', 'customer.name'],
                'sortable' => [
                    'document_number' => 'document_number', 'document_date' => 'document_date',
                    'total_incl' => 'total_incl', 'status' => 'status',
                ],
                'dateColumn' => 'document_date',
                'defaultSort' => ['document_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered invoice list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->invoicesQuery($request), fn (SalesDocument $d) => [
            $d->document_number, $d->customer?->name, $d->branch?->name, $d->document_date?->toDateString(),
            ucwords(str_replace('_', ' ', $d->status)),
            $d->payments->contains(fn ($p) => $p->method === 'account') ? 'account' : 'paid',
            number_format((float) $d->total_incl, 2, '.', ''),
        ]);

        return ListExport::respond($request, 'tax-invoices', 'Tax Invoices',
            ['Invoice No', 'Customer', 'Branch', 'Date', 'Status', 'Tender', 'Total'], $rows);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Sales/Invoices/Index', [
            'invoices' => $this->invoicesQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (SalesDocument $d) => [
                    'id' => $d->id,
                    'document_number' => $d->document_number,
                    'customer' => $d->customer?->name,
                    'customer_id' => $d->customer_id,
                    'branch' => $d->branch?->name,
                    'document_date' => $d->document_date->toDateString(),
                    'total_incl' => (float) $d->total_incl,
                    'status' => $d->status,
                    'on_account' => $d->payments->contains(fn ($p) => $p->method === 'account'),
                ]),
            'stats' => [
                'today_count' => (int) SalesDocument::seen()->where('document_type', 'invoice')
                    ->onDay('document_date', now()->toDateString())->count(),
                'today_total' => round((float) SalesDocument::seen()->where('document_type', 'invoice')
                    ->onDay('document_date', now()->toDateString())->sum('total_incl'), 2),
            ],
            // Comes after the page: it looks at every invoice that was ever sold on account.
            'awaiting' => Inertia::defer(fn () => app(ArReceiptService::class)->openCount(app(BranchContext::class)->seen())),
            'filters' => $this->listFilters($request),
        ]);
    }

    public function show(SalesDocument $invoice): Response
    {
        abort_unless($invoice->document_type === 'invoice', 404);

        $invoice->load('customer:id,name,customer_number', 'branch:id,name',
            'salesperson:id,name', 'lines.part:id,part_number', 'payments',
            'parent:id,document_number,document_type,parent_id', 'parent.parent:id,document_number,document_type',
            'children:id,document_number,document_type,parent_id,total_incl,document_date');

        return Inertia::render('Sales/Invoices/Show', [
            'invoice' => $this->present($invoice),
            'creditNotes' => $invoice->children
                ->where('document_type', 'credit_note')
                ->map(fn ($c) => [
                    'id' => $c->id, 'document_number' => $c->document_number,
                    'document_date' => $c->document_date->toDateString(), 'total_incl' => (float) $c->total_incl,
                ])->values(),
            'related' => $this->related($invoice),
            'car' => $this->car($invoice),
        ]);
    }

    /** Which car were these parts for? Then they show in the life of that car. */
    public function forCar(Request $request, SalesDocument $invoice): RedirectResponse
    {
        abort_unless($invoice->document_type === 'invoice', 404);
        $id = $request->validate(['vehicle_id' => ['nullable', Rule::exists('customer_vehicles', 'id')->where('customer_id', $invoice->customer_id)]])['vehicle_id'] ?? null;
        $invoice->update(['vehicle_id' => $id]);

        return back()->with('success', $id ? 'Saved. The parts show on the page of the car.' : 'Saved.');
    }

    /** @return array{id:?int, choices:list<array{id:int,label:string}>}|null null when the shop repairs no cars or this customer has none */
    private function car(SalesDocument $invoice): ?array
    {
        if (! app(FeatureService::class)->enabled('workshop') || ! $invoice->customer_id || JobCard::where('sales_document_id', $invoice->id)->exists()) {
            return null;
        }
        $cars = CustomerVehicle::where('customer_id', $invoice->customer_id)->with('make:id,name', 'model:id,name')->orderBy('registration')->limit(100)->get();

        return $cars->isEmpty() ? null : ['id' => $invoice->vehicle_id, 'choices' => $cars->map(fn ($v) => ['id' => $v->id, 'label' => $v->label()])->all()];
    }

    public function print(SalesDocument $invoice, DocumentPaper $paper): HttpResponse
    {
        abort_unless($invoice->document_type === 'invoice', 404);

        return $paper->pdf('invoice', $invoice)->stream("{$invoice->document_number}.pdf");
    }

    /** 80mm thermal receipt (Module 2.4). */
    public function receipt(SalesDocument $invoice, DocumentPdfService $pdf): HttpResponse
    {
        abort_unless($invoice->document_type === 'invoice', 404);
        $invoice->load('customer', 'branch', 'lines', 'payments', 'salesperson');

        $copies = max(1, (int) app(\App\Services\SettingsService::class)->get('documents.receipt_copies', $invoice->branch_id));

        if ($fiscal = app(FiscalDocuments::class)->of($invoice->id)) {
            return $pdf->slip('print.fiscal-receipt', ['f' => app(FiscalPaper::class)->receipt($fiscal), 'doc' => $invoice, 'copies' => $copies, 'cashier' => $invoice->salesperson?->name], $invoice->branch_id)
                ->stream("{$invoice->document_number}-receipt.pdf");
        }

        return $pdf->slip('print.sales-receipt', ['invoice' => $invoice, 'copies' => $copies], $invoice->branch_id)
            ->stream("{$invoice->document_number}-receipt.pdf");
    }

    private function present(SalesDocument $invoice): array
    {
        return [
            'id' => $invoice->id,
            'document_number' => $invoice->document_number,
            'status' => $invoice->status,
            'customer' => $invoice->customer?->only(['id', 'name', 'customer_number']),
            'branch' => $invoice->branch?->name,
            'branch_id' => $invoice->branch_id,
            'salesperson' => $invoice->salesperson?->name,
            'salesperson_id' => $invoice->salesperson_id,
            'document_date' => $invoice->document_date->toDateString(),
            'subtotal_excl' => (float) $invoice->subtotal_excl,
            'discount_amount' => (float) $invoice->discount_amount,
            'vat_amount' => (float) $invoice->vat_amount,
            'deposits_total' => (float) $invoice->deposits_total,
            'total_incl' => (float) $invoice->total_incl,
            'deposits' => $invoice->exchangeDeposits()->with('part:id,part_number')->get()->map(fn ($d) => ['id' => $d->id, 'part_id' => $d->part_id, 'part_number' => $d->part?->part_number, 'amount' => (float) $d->amount, 'status' => $d->status]),
            'may_credit_account' => $invoice->customer_id && Customer::whereKey($invoice->customer_id)->where('is_walk_in', false)->where('type', '!=', 'cash')->exists(),
            'lines' => $invoice->lines->map(fn ($l) => [
                'id' => $l->id,
                'part_id' => $l->part_id,
                'part_number' => $l->part?->part_number,
                'description' => $l->description,
                'qty' => (float) $l->qty,
                'unit_price' => (float) $l->unit_price,
                'discount_pct' => (float) $l->discount_pct,
                'vat_amount' => (float) $l->vat_amount,
                'line_total_incl' => (float) $l->line_total_incl,
                'kit_ref' => $l->kit_ref, 'kit_name' => $l->kit_name,
                'qty_credited' => (float) $l->qty_credited,
                'qty_creditable' => (float) $l->qty - (float) $l->qty_credited,
            ]),
            'payments' => $invoice->payments->map->forPage(),
        ];
    }

    /**
     * Everything this invoice is connected to (UI-13): the quote→order chain it
     * came from, the credit notes and receipts raised against it, its GL
     * journal and the workshop job that produced it.
     *
     * @return array<string,mixed>
     */
    private function related(SalesDocument $invoice): array
    {
        $order = $invoice->parent?->document_type === 'order' ? $invoice->parent : null;
        $quote = $order?->parent?->document_type === 'quotation'
            ? $order->parent
            : ($invoice->parent?->document_type === 'quotation' ? $invoice->parent : null);

        $receipts = ReceiptAllocation::query()
            ->where('document_id', $invoice->id)
            ->with('receipt:id,receipt_number,receipt_date,amount')
            ->get()
            ->map(fn (ReceiptAllocation $a) => [
                'id' => $a->receipt_id,
                'receipt_number' => $a->receipt?->receipt_number,
                'receipt_date' => $a->receipt?->receipt_date?->toDateString(),
                'amount' => (float) $a->amount,
            ])
            ->filter(fn ($r) => $r['receipt_number'] !== null)
            ->values();

        $journal = $invoice->gl_journal_id
            ? GlJournal::query()->find($invoice->gl_journal_id, ['id', 'journal_number'])
            : null;

        $job = JobCard::query()
            ->where('sales_document_id', $invoice->id)
            ->first(['id', 'job_number', 'vehicle_id', 'technician_id']);

        return [
            'quote' => $quote?->only(['id', 'document_number']),
            'order' => $order?->only(['id', 'document_number']),
            'layby' => Layby::where('invoice_id', $invoice->id)->first(['id', 'layby_number'])?->only(['id', 'layby_number']),
            'receipts' => $receipts,
            'journal' => $journal?->only(['id', 'journal_number']),
            'job' => $job?->only(['id', 'job_number']),
        ];
    }
}
