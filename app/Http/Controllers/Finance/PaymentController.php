<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\ApPaymentService;
use App\Services\BranchContext;
use App\Services\Companies;
use App\Services\WeOweService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PaymentController extends Controller
{
    use ListQuery;

    private function paymentsQuery(Request $request): Builder
    {
        return $this->listApply(
            SupplierPayment::seen()->with('supplier:id,name')
                ->when($request->string('method')->toString(), fn ($q, $m) => $q->where('method', $m)),
            $request,
            [
                'searchable' => ['payment_number', 'reference', 'batch_ref', 'supplier.name'],
                'sortable' => [
                    'payment_number' => 'payment_number', 'payment_date' => 'payment_date',
                    'method' => 'method', 'amount' => 'amount', 'allocated' => 'allocated',
                ],
                'dateColumn' => 'payment_date',
                'defaultSort' => ['payment_date' => 'desc', 'id' => 'desc'],
            ]
        );
    }

    /** The filtered payment list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->paymentsQuery($request), fn (SupplierPayment $p) => [
            $p->payment_number, $p->payment_date->toDateString(), $p->supplier?->name,
            ucwords(str_replace('_', ' ', $p->method)),
            number_format((float) $p->amount, 2, '.', ''),
            number_format((float) $p->allocated, 2, '.', ''),
            $p->reference ?? '—', $p->batch_ref ?? '—',
        ]);

        return ListExport::respond($request, 'supplier-payments', 'Pay suppliers',
            ['Payment No', 'Date', 'Supplier', 'Method', 'Amount', 'Allocated', 'Reference', 'Batch'], $rows);
    }

    public function index(Request $request, ApPaymentService $ap): Response
    {
        $asOf = $request->date('as_of')?->toDateString() ?? now()->toDateString();

        return Inertia::render('Finance/Payments/Index', [
            'payments' => $this->paymentsQuery($request)
                ->pages(15)
                ->through(fn (SupplierPayment $p) => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'supplier' => $p->supplier?->name,
                    'supplier_id' => $p->supplier_id,
                    'payment_date' => $p->payment_date->toDateString(),
                    'method' => $p->method,
                    'paid' => $p->paidIn(),
                    'amount' => (float) $p->amount,
                    'batch_ref' => $p->batch_ref,
                ]),
            'ageing' => $ap->ageing($asOf),
            'filters' => array_merge($this->listFilters($request, ['method']), ['as_of' => $asOf]),
        ]);
    }

    public function show(SupplierPayment $payment): Response
    {
        $payment->load([
            'supplier:id,name,supplier_number',
            'branch:id,name',
            'paidBy:id,name',
            'journal:id,journal_number',
            'allocations.payable',
        ]);

        return Inertia::render('Finance/Payments/Show', [
            'payment' => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'payment_date' => $payment->payment_date->toDateString(),
                'method' => $payment->method,
                'paid' => $payment->paidIn(),
                'amount' => (float) $payment->amount,
                'allocated' => (float) $payment->allocated,
                'unallocated' => round((float) $payment->amount - (float) $payment->allocated, 2),
                'reference' => $payment->reference,
                'batch_ref' => $payment->batch_ref,
                'notes' => $payment->notes,
                'posted_at' => $payment->posted_at?->toDateTimeString(),
                'supplier' => $payment->supplier ? [
                    'id' => $payment->supplier->id,
                    'name' => $payment->supplier->name,
                    'supplier_number' => $payment->supplier->supplier_number,
                ] : null,
                'branch' => $payment->branch ? ['id' => $payment->branch->id, 'name' => $payment->branch->name] : null,
                'paid_by' => $payment->paidBy ? ['id' => $payment->paidBy->id, 'name' => $payment->paidBy->name] : null,
                'journal' => $payment->journal ? ['id' => $payment->journal->id, 'journal_number' => $payment->journal->journal_number] : null,
                'allocations' => $payment->allocations->map(fn ($a) => [
                    'id' => $a->id,
                    'supplier_invoice_id' => $a->supplier_invoice_id,
                    'expense_id' => $a->payable instanceof Expense ? $a->payable_id : null,
                    'invoice_number' => $a->payable?->invoice_number ?? $a->payable?->expense_number,
                    'supplier_ref' => $a->payable?->supplier_ref ?? $a->payable?->reference,
                    'invoice_date' => ($a->payable?->invoice_date ?? $a->payable?->expense_date)?->toDateString(),
                    'invoice_total' => (float) ($a->payable?->total ?? 0),
                    'amount' => (float) $a->amount,
                ])->values(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Finance/Payments/Create', [
            'branches' => app(BranchContext::class)->choices(),
            'preselected' => $request->integer('supplier_id') ?: null,
        ]);
    }

    public function supplierLookup(Request $request, ApPaymentService $ap): JsonResponse
    {
        if ($request->filled('supplier_id')) {
            $supplier = Supplier::findOrFail($request->integer('supplier_id'));

            return response()->json([
                'supplier' => $supplier->only(['id', 'name', 'supplier_number']),
                'ap_balance' => $supplier->apBalance(),
                'open_invoices' => $ap->openInvoices($supplier, app(Companies::class)->around($request->integer('branch_id') ?: app(BranchContext::class)->current()->id)),
            ]);
        }

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['suppliers' => []]);
        }

        return response()->json([
            'suppliers' => Supplier::active()
                ->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('supplier_number', 'like', "%{$q}%"))
                ->orderBy('name')->limit(8)->get(['id', 'name', 'supplier_number'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'supplier_number' => $s->supplier_number]),
        ]);
    }

    public function store(Request $request, ApPaymentService $ap): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'branch_id' => ['required', 'exists:branches,id'],
            'payment_date' => ['required', 'date'],
            'method' => ['required', 'in:eft,cash,cheque,bank_transfer,card'],
            'way' => ['nullable', 'integer', 'required_if:method,card'],
            'amount_fc' => ['nullable', 'numeric', 'gt:0'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:100'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.supplier_invoice_id' => ['required_without:allocations.*.expense_id', 'exists:supplier_invoices,id'],
            'allocations.*.expense_id' => ['nullable', 'exists:expenses,id'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ]);

        try {
            $payment = $ap->postPayment(
                Supplier::findOrFail($data['supplier_id']),
                $data['branch_id'],
                $data['method'],
                (float) $data['amount'],
                $data['allocations'] ?? [],
                $data['reference'] ?? null,
                $data['payment_date'],
                $request->user()->id,
                paidWith: array_filter(['way' => $data['way'] ?? null, 'amount_fc' => $data['amount_fc'] ?? null]),
            );
        } catch (DomainException $e) {
            return back()->withErrors(['payment' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->route('finance.payments.index')
            ->with('success', "Payment {$payment->payment_number} saved.");
    }

    // ── Payment run ──────────────────────────────────────────────────────

    public function runIndex(Request $request, ApPaymentService $ap): Response
    {
        $items = app(WeOweService::class)->items(app(BranchContext::class)->seen());
        $names = Supplier::withTrashed()->whereIn('id', $items->pluck('supplier_id'))->pluck('name', 'id');
        $due = $items->map(fn (array $i) => ['key' => "{$i['kind']}-{$i['id']}", 'kind' => $i['kind'], 'id' => $i['id'], 'invoice_number' => $i['number'], 'what' => $i['what'],
            'supplier' => $names[$i['supplier_id']] ?? null, 'supplier_id' => $i['supplier_id'], 'due_date' => $i['due'], 'outstanding' => $i['owing']])->values();

        return Inertia::render('Finance/PaymentRun/Index', [
            'dueInvoices' => $due,
            'branches' => app(BranchContext::class)->choices(),
            'preselected' => $request->integer('supplier_id') ?: null,
        ]);
    }

    public function runExecute(Request $request, ApPaymentService $ap): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'method' => ['required', 'in:eft,cash,cheque,bank_transfer'],
            'invoice_ids' => ['required_without:bill_ids', 'array'],
            'invoice_ids.*' => ['integer', 'exists:supplier_invoices,id'],
            'bill_ids' => ['array'],
            'bill_ids.*' => ['integer', 'exists:expenses,id'],
        ]);

        try {
            $result = $ap->runBatch($data['invoice_ids'] ?? [], $data['branch_id'], $data['method'], $request->user()->id, $data['bill_ids'] ?? []);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['run' => $e->getMessage()]);
        }

        return redirect()->route('finance.payments.index')
            ->with('success', count($result['payments'])." payment(s) saved. Batch {$result['batch_ref']}.");
    }
}
