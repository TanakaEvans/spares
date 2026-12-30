<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\ApprovalDeniedException;
use App\Exceptions\DomainException;
use App\Exceptions\ExpenseRefusedException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\RepeatingBill;
use App\Models\Supplier;
use App\Services\BranchContext;
use App\Services\BusinessRules;
use App\Services\CashPlaces;
use App\Services\Departments;
use App\Services\ExpenseService;
use App\Services\PricingService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ExpenseController extends Controller
{
    use ListQuery;

    private function listed(Request $request): Builder
    {
        return $this->listApply(
            Expense::seen()->with('kind', 'supplier:id,name', 'branch:id,name', 'paidAccount')
                ->when($request->integer('kind'), fn ($q, $k) => $q->where('gl_account_id', $k))
                ->when(array_key_exists((string) $request->query('from'), Expense::PAID_FROM), fn ($q) => $q->where('paid_from', $request->query('from')))
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s)),
            $request,
            ['searchable' => ['expense_number', 'payee', 'reference', 'note', 'supplier.name'], 'dateColumn' => 'expense_date',
                'sortable' => ['expense_number' => 'expense_number', 'expense_date' => 'expense_date', 'total' => 'total'],
                'defaultSort' => ['expense_date' => 'desc', 'id' => 'desc']]
        );
    }

    public function index(Request $request): Response
    {
        $month = Expense::seen()->where('status', '!=', 'cancelled')->fromDay('expense_date', today()->startOfMonth())->untilDay('expense_date', today()->endOfMonth());

        return Inertia::render('Finance/Expenses/Index', [
            'expenses' => $this->listed($request)->pages(20)->withQueryString()->through(fn (Expense $e) => $this->line($e)),
            'kinds' => $this->kinds(),
            'places' => Expense::PAID_FROM,
            'stats' => ['month' => (float) (clone $month)->sum('total'), 'unpaid' => (float) Expense::seen()->where('status', 'unpaid')->sum('total')],
            'filters' => $this->listFilters($request, ['kind', 'from', 'status']),
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        return ListExport::respond($request, 'expenses', 'Expenses', ['Number', 'Date', 'For', 'Paid to', 'Paid from', 'Before VAT', 'VAT', 'Total', 'Status'],
            new ListRows($this->listed($request), fn (Expense $e) => [$e->expense_number, $e->expense_date->toDateString(), $e->kind->plain(), $e->paidTo() ?? '—', Expense::PAID_FROM[$e->paid_from],
                $e->amount_excl, $e->vat_amount, $e->total, $e->status]));
    }

    public function create(Request $request, BranchContext $branches, CashPlaces $cash, BusinessRules $rules, PricingService $pricing): Response
    {
        $repeating = $request->integer('repeating') ? RepeatingBill::reachable()->with('supplier:id,name')->find($request->integer('repeating')) : null;
        $branch = $repeating?->branch_id ?? $branches->current()->id;
        $anywhere = $request->user()->mayUse(ExpenseService::ANYWHERE);

        return Inertia::render('Finance/Expenses/Create', [
            'kinds' => $this->kinds(),
            'branches' => $branches->choices(),
            'departments' => app(Departments::class)->choices(),
            'places' => $anywhere ? Expense::PAID_FROM : ['till' => Expense::PAID_FROM['till']],
            'banks' => $anywhere ? $cash->banksHere()->map(fn (GlAccount $a) => ['id' => $a->id, 'label' => $a->label])->values() : [],
            'suppliers' => $anywhere ? Supplier::active()->orderBy('name')->get(['id', 'name', 'vat_number'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'vat' => (bool) $s->vat_number]) : [],
            'vatRate' => $pricing->vatRate(),
            'approval' => ['over' => $rules->isOn('expense', $branch) ? $rules->limit('expense', $branch) : null, 'self' => $rules->passes($request->user(), 'expense', $rules->isOn('expense', $branch) ? $rules->limit('expense', $branch) + 0.01 : 0, $branch)],
            'slipOver' => $rules->isOn('slip', $branch) ? $rules->limit('slip', $branch) : null,
            'start' => ['branch_id' => $branch, 'expense_date' => today()->toDateString()] + ($repeating ? [
                'gl_account_id' => $repeating->gl_account_id, 'total' => (float) $repeating->usual_amount, 'supplier_id' => $repeating->supplier_id,
                'payee' => $repeating->supplier?->name ?? $repeating->payee, 'repeating_bill_id' => $repeating->id,
            ] : ['gl_account_id' => $request->integer('kind') ?: null]),
            'repeating' => $repeating?->only('id', 'name'),
        ]);
    }

    public function store(Request $request, ExpenseService $expenses): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'gl_account_id' => ['required', 'integer'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('branch_id', $request->integer('branch_id'))],
            'total' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'vat_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_from' => ['required', Rule::in(array_keys(Expense::PAID_FROM))],
            'paid_account_id' => ['nullable', 'integer'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'payee' => ['nullable', 'string', 'max:150'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:expense_date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
            'slip' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'repeating_bill_id' => ['nullable', Rule::exists('repeating_bills', 'id')->where('branch_id', $request->integer('branch_id'))],
            'ask' => ['nullable', 'boolean'],
            'approver_username' => ['nullable', 'string', 'max:150'],
            'approver_password' => ['nullable', 'string', 'max:255'],
        ], ['gl_account_id.required' => 'Choose what it was for.', 'total.required' => 'Enter how much it was.', 'expense_date.before_or_equal' => 'The date cannot be in the future.']);

        try {
            if ($request->boolean('ask')) {
                $expenses->ask($data, $request->user(), $request->file('slip'));

                return redirect()->route($request->user()->mayUse('finance.expenses.index') ? 'finance.expenses.index' : 'finance.expenses.create')
                    ->with('warning', 'Sent for approval. Nothing is paid or written in the books yet. You will get a message.');
            }
            $expense = $expenses->record($data, $request->user(), $request->file('slip'));
        } catch (ExpenseRefusedException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        } catch (ApprovalDeniedException $e) {
            return back()->withErrors(['approver' => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors(['expense' => $e->userMessage()]);
        }

        return ($request->user()->mayUse('finance.expenses.show') ? redirect()->route('finance.expenses.show', $expense) : redirect()->route('finance.expenses.create'))
            ->with('success', "Expense {$expense->expense_number} saved.");
    }

    public function show(Expense $expense): Response
    {
        $expense->load('kind', 'supplier:id,name', 'branch:id,name', 'paidAccount', 'journal:id,journal_number', 'createdBy:id,name', 'approvedBy:id,name', 'cancelledBy:id,name', 'allocations.payment');

        return Inertia::render('Finance/Expenses/Show', ['expense' => $this->line($expense) + [
            'amount_excl' => (float) $expense->amount_excl, 'vat' => (float) $expense->vat_amount, 'reference' => $expense->reference, 'note' => $expense->note,
            'due_date' => $expense->due_date?->toDateString(), 'owing' => $expense->status === 'unpaid' ? round((float) $expense->total - $expense->paidAmount(), 2) : 0,
            'slip' => $expense->slip_path ? (str_ends_with($expense->slip_path, '.pdf') ? 'pdf' : 'image') : null,
            'journal' => $expense->journal?->only('id', 'journal_number'), 'by' => $expense->createdBy?->only('id', 'name'), 'approved_by' => $expense->approvedBy?->only('id', 'name'),
            'cancelled' => $expense->cancelled_at ? ['when' => $expense->cancelled_at->toDateTimeString(), 'by' => $expense->cancelledBy?->name, 'why' => $expense->cancel_reason] : null,
            'payments' => $expense->allocations->map(fn ($a) => ['id' => $a->payment_id, 'number' => $a->payment->payment_number, 'date' => $a->payment->payment_date->toDateString(), 'amount' => (float) $a->amount])->values(),
        ]]);
    }

    public function slip(Expense $expense): HttpResponse
    {
        abort_unless($expense->slip_path && Storage::disk('local')->exists($expense->slip_path), 404);

        return Storage::disk('local')->response($expense->slip_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(Request $request, Expense $expense, ExpenseService $expenses): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Say why.']);
        try {
            $expenses->cancel($expense, $request->user(), $data['reason']);
        } catch (DomainException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', "Expense {$expense->expense_number} is cancelled.");
    }

    private function kinds()
    {
        return GlAccount::expenseKinds()->orderBy('id')->get()->map(fn (GlAccount $a) => ['id' => $a->id, 'label' => $a->plain(), 'icon' => $a->icon, 'vat' => $a->default_vat]);
    }

    private function line(Expense $e): array
    {
        return ['id' => $e->id, 'expense_number' => $e->expense_number, 'date' => $e->expense_date->toDateString(), 'kind' => $e->kind->plain(), 'kind_id' => $e->gl_account_id, 'payee' => $e->paidTo(), 'supplier_id' => $e->supplier_id,
            'branch' => $e->branch?->name, 'from' => $e->paid_from === 'bank' ? $e->paidAccount?->plain() : Expense::PAID_FROM[$e->paid_from], 'total' => (float) $e->total, 'status' => $e->status, 'has_slip' => (bool) $e->slip_path];
    }
}
