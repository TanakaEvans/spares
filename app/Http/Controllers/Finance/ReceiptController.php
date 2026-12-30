<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Services\ArReceiptService;
use App\Services\BranchContext;
use App\Services\Companies;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReceiptController extends Controller
{
    use ListQuery;

    private function receiptsQuery(Request $request): Builder
    {
        return $this->listApply(
            CustomerReceipt::seen()->with('customer:id,name')
                ->when($request->string('method')->toString(), fn ($q, $m) => $q->where('method', $m)),
            $request,
            [
                'searchable' => ['receipt_number', 'reference', 'customer.name'],
                'sortable' => [
                    'receipt_number' => 'receipt_number', 'receipt_date' => 'receipt_date',
                    'method' => 'method', 'amount' => 'amount', 'allocated' => 'allocated',
                ],
                'dateColumn' => 'receipt_date',
                'defaultSort' => ['receipt_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered receipt list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->receiptsQuery($request), fn (CustomerReceipt $r) => [
            $r->receipt_number, $r->receipt_date->toDateString(), $r->customer?->name,
            ucwords(str_replace('_', ' ', $r->method)),
            number_format((float) $r->amount, 2, '.', ''),
            number_format((float) $r->allocated, 2, '.', ''),
            number_format($r->unallocated(), 2, '.', ''),
            $r->reference ?? '—',
        ]);

        return ListExport::respond($request, 'customer-receipts', 'Money received',
            ['Receipt No', 'Date', 'Customer', 'Method', 'Amount', 'Allocated', 'Unallocated', 'Reference'], $rows);
    }

    public function index(Request $request, ArReceiptService $ar): Response
    {
        $asOf = $request->date('as_of')?->toDateString() ?? now()->toDateString();

        return Inertia::render('Finance/Receipts/Index', [
            'receipts' => $this->receiptsQuery($request)
                ->pages(15)
                ->through(fn (CustomerReceipt $r) => [
                    'id' => $r->id,
                    'receipt_number' => $r->receipt_number,
                    'customer' => $r->customer?->name,
                    'customer_id' => $r->customer_id,
                    'receipt_date' => $r->receipt_date->toDateString(),
                    'method' => $r->method,
                    'paid' => $r->paidIn(),
                    'amount' => (float) $r->amount,
                    'unallocated' => $r->unallocated(),
                ]),
            'ageing' => $ar->ageing($asOf),
            'filters' => array_merge($this->listFilters($request, ['method']), ['as_of' => $asOf]),
        ]);
    }

    public function show(CustomerReceipt $receipt): Response
    {
        $receipt->load([
            'customer:id,name,customer_number',
            'branch:id,name',
            'receivedBy:id,name',
            'journal:id,journal_number',
            'allocations.invoice:id,document_number,document_date,total_incl,status',
        ]);

        return Inertia::render('Finance/Receipts/Show', [
            'receipt' => [
                'id' => $receipt->id,
                'receipt_number' => $receipt->receipt_number,
                'receipt_date' => $receipt->receipt_date->toDateString(),
                'method' => $receipt->method,
                'paid' => $receipt->paidIn(),
                'amount' => (float) $receipt->amount,
                'allocated' => (float) $receipt->allocated,
                'unallocated' => $receipt->unallocated(),
                'reference' => $receipt->reference,
                'notes' => $receipt->notes,
                'posted_at' => $receipt->posted_at?->toDateTimeString(),
                'customer' => $receipt->customer ? [
                    'id' => $receipt->customer->id,
                    'name' => $receipt->customer->name,
                    'customer_number' => $receipt->customer->customer_number,
                ] : null,
                'branch' => $receipt->branch ? ['id' => $receipt->branch->id, 'name' => $receipt->branch->name] : null,
                'received_by' => $receipt->receivedBy ? ['id' => $receipt->receivedBy->id, 'name' => $receipt->receivedBy->name] : null,
                'journal' => $receipt->journal ? ['id' => $receipt->journal->id, 'journal_number' => $receipt->journal->journal_number] : null,
                'allocations' => $receipt->allocations->map(fn ($a) => [
                    'id' => $a->id,
                    'document_id' => $a->document_id,
                    'document_number' => $a->invoice?->document_number,
                    'document_date' => $a->invoice?->document_date?->toDateString(),
                    'document_total' => (float) ($a->invoice?->total_incl ?? 0),
                    'amount' => (float) $a->amount,
                ])->values(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Finance/Receipts/Create', [
            'branches' => app(BranchContext::class)->choices(),
            'preselected' => $request->integer('customer_id') ?: null,
        ]);
    }

    /** Customer search + their open invoices (for the allocation grid). */
    public function customerLookup(Request $request, ArReceiptService $ar): JsonResponse
    {
        if ($request->filled('customer_id')) {
            $customer = Customer::findOrFail($request->integer('customer_id'));

            return response()->json([
                'customer' => $customer->only(['id', 'name', 'customer_number']),
                'ar_balance' => $customer->arBalance(),
                'open_invoices' => $ar->openInvoices($customer, app(Companies::class)->around($request->integer('branch_id') ?: app(BranchContext::class)->current()->id)),
            ]);
        }

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['customers' => []]);
        }

        return response()->json([
            'customers' => Customer::where('is_walk_in', false)->active()
                ->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('customer_number', 'like', "%{$q}%"))
                ->orderBy('name')->limit(8)->get(['id', 'name', 'customer_number'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'customer_number' => $c->customer_number]),
        ]);
    }

    public function store(Request $request, ArReceiptService $ar): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'branch_id' => ['required', 'exists:branches,id'],
            'receipt_date' => ['required', 'date'],
            'method' => ['required', 'in:cash,card,eft,bank_transfer'],
            'way' => ['nullable', 'integer'],
            'amount_fc' => ['nullable', 'numeric', 'gt:0'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:100'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.document_id' => ['required', 'exists:sales_documents,id'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ]);

        try {
            $receipt = $ar->postReceipt(
                Customer::findOrFail($data['customer_id']),
                $data['branch_id'],
                $data['method'],
                (float) $data['amount'],
                $data['allocations'] ?? [],
                $data['reference'] ?? null,
                $data['receipt_date'],
                $request->user()->id,
                array_filter(['way' => $data['way'] ?? null, 'amount_fc' => $data['amount_fc'] ?? null]),
            );
        } catch (DomainException $e) {
            return back()->withErrors(['receipt' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()]);
        }

        return redirect()->route('finance.receipts.index')
            ->with('success', "Money received: {$receipt->receipt_number} saved.");
    }
}
