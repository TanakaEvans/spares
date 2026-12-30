<?php

namespace App\Services;

use App\Exceptions\ApprovalNeededException;
use App\Exceptions\ExpenseRefusedException;
use App\Models\ApprovalRequest;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\RepeatingBill;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Books;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Money out that is not stock (docs/product/04 §4.5). Saved once, never changed: a mistake is cancelled. */
class ExpenseService
{
    /** Permission to pay from anywhere but the till. */
    public const ANYWHERE = 'spend.anywhere';

    public function __construct(
        private readonly GlPostingService $gl,
        private readonly NumberSequenceService $sequences,
        private readonly CashPlaces $cash,
        private readonly BusinessRules $rules,
        private readonly SupervisorApprovalService $supervisor,
        private readonly PricingService $pricing,
        private readonly AuditLogService $audit,
    ) {}

    /** The VAT inside an amount that has VAT in it. */
    public function vatIn(float $total): float
    {
        $rate = $this->pricing->vatRate();

        return round($total * $rate / (100 + $rate), 2);
    }

    /**
     * @param  array{branch_id:int,expense_date:string,gl_account_id:int,total:float|string,paid_from:string,vat_amount?:float|string|null,paid_account_id?:?int,supplier_id?:?int,payee?:?string,due_date?:?string,reference?:?string,note?:?string,repeating_bill_id?:?int,approver_username?:?string,approver_password?:?string}  $data
     */
    public function record(array $data, User $by, ?UploadedFile $slip = null, ?User $approvedBy = null): Expense
    {
        $branch = (int) $data['branch_id'];
        $total = round((float) $data['total'], 2);
        $from = $data['paid_from'];
        $payee = trim((string) ($data['payee'] ?? '')) ?: null;
        $kind = GlAccount::expenseKinds()->find($data['gl_account_id'])
            ?? GlAccount::where('account_code', Books::OUTSIDE_WORK)->find($data['gl_account_id']) // from a job card: OutsideWorkService
            ?? throw new ExpenseRefusedException('Choose what it was for.', 'gl_account_id');
        if ($total <= 0) {
            throw new ExpenseRefusedException('Enter how much it was.', 'total');
        }
        if ($from !== 'till' && ! $by->mayUse(self::ANYWHERE)) {
            throw new ExpenseRefusedException('You may only pay expenses from the till.', 'paid_from');
        }
        $vat = round((float) ($data['vat_amount'] ?? 0), 2);
        if ($vat < 0 || $vat > $this->vatIn($total) + 0.01) {
            throw new ExpenseRefusedException('The VAT cannot be more than '.app(CurrencyService::class)->say($this->vatIn($total)).' on this amount.', 'vat_amount');
        }
        $kept = $approvedBy ? ($data['slip_path'] ?? null) : null; // sent in when it was asked
        if (! $slip && ! $kept && $this->rules->over('slip', $total, $branch)) {
            throw new ExpenseRefusedException('An expense this large needs a photo of the slip.', 'slip');
        }
        if ($from === 'later' && empty($data['supplier_id']) && ! $payee) {
            throw new ExpenseRefusedException('Say who must be paid.', 'payee');
        }
        $this->gl->openPeriodFor($data['expense_date']);

        $approver = null;
        if ($this->rules->over('expense', $total, $branch)) {
            if (! $approvedBy && ! empty($data['ask']) && ! $this->rules->passes($by, 'expense', $total, $branch)) {
                throw new ApprovalNeededException('expense', $total, $kind->plain().($payee ? " for {$payee}" : ''));
            }
            $approver = $approvedBy ?? ($this->rules->passes($by, 'expense', $total, $branch) ? $by
                : $this->supervisor->approve($data['approver_username'] ?? null, $data['approver_password'] ?? null, config('business_rules.expense.approve'),
                    'money.expense_approved', ['amount' => $total, 'kind' => $kind->plain()], $by->id,
                    'expense', $total, $branch, 'Expense: '.$kind->plain().($payee ? " for {$payee}" : '')));
        }

        $path = $slip?->store("slips/{$branch}/".now()->format('Y-m'), 'local') ?: $kept;
        try {
            return DB::transaction(function () use ($data, $by, $branch, $total, $vat, $from, $payee, $kind, $approver, $path) {
                $supplier = $this->supplier($data['supplier_id'] ?? null, $payee, $from === 'later');
                $paid = $this->paidAccount($from, $data['paid_account_id'] ?? null);
                if ($paid && $from !== 'owner') {
                    $this->cash->assertEnough($paid, $branch, $total);
                }
                $expense = Expense::create([
                    'expense_number' => $this->sequences->next('expense', $branch),
                    'branch_id' => $branch, 'expense_date' => $data['expense_date'], 'gl_account_id' => $kind->id,
                    'due_date' => $from === 'later' ? ($data['due_date'] ?? null) ?: now()->parse($data['expense_date'])->addDays((int) $supplier->payment_terms_days)->toDateString() : null,
                    'supplier_id' => $supplier?->id, 'payee' => $supplier ? null : $payee,
                    'amount_excl' => round($total - $vat, 2), 'vat_amount' => $vat, 'total' => $total,
                    'paid_from' => $from, 'paid_account_id' => $paid?->id,
                    'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'slip_path' => $path,
                    'status' => $from === 'later' ? 'unpaid' : 'paid',
                    'repeating_bill_id' => $data['repeating_bill_id'] ?? null,
                    'approved_by' => $approver?->id, 'created_by' => $by->id,
                ]);
                $what = $kind->plain().($expense->paidTo() ? " — {$expense->paidTo()}" : '');
                $journal = $this->gl->post('expense', $expense->expense_date, "Expense {$expense->expense_number}: {$what}", array_values(array_filter([
                    ['account' => $kind, 'debit' => round($total - $vat, 2), 'description' => $what, 'department' => $data['department_id'] ?? null],
                    $vat > 0 ? ['account' => Books::VAT_INPUT, 'debit' => $vat, 'description' => 'VAT'] : null,
                    ['account' => $paid ?? Books::CREDITORS, 'credit' => $total, 'description' => Expense::PAID_FROM[$from]],
                ])), $expense->expense_number, Expense::class, $expense->id, $branch, $by->id, fromSubLedger: true);
                $expense->update(['gl_journal_id' => $journal->id]);

                if ($expense->repeating_bill_id) {
                    RepeatingBill::whereKey($expense->repeating_bill_id)->lockForUpdate()->first()?->moveOn();
                }

                return $expense;
            });
        } catch (Throwable $e) {
            if ($path && $path !== $kept) {
                Storage::disk('local')->delete($path); // nothing was saved, so its slip goes too
            }
            throw $e;
        }
    }

    /**
     * Send it for approval: nothing is in the books until the last yes. Not from the till or petty cash,
     * because that money leaves the drawer now.
     */
    public function ask(array $data, User $by, ?UploadedFile $slip = null): ?ApprovalRequest
    {
        if (in_array($data['paid_from'], ['till', 'petty'], true)) {
            throw new ExpenseRefusedException('Cash from a drawer needs a login on the spot.', 'approver');
        }
        if (! empty($data['repeating_bill_id']) && ApprovalRequest::where('rule', 'expense')->where('status', 'waiting')->where('payload->repeating_bill_id', (int) $data['repeating_bill_id'])->exists()) {
            throw new ExpenseRefusedException('This bill already waits for approval.', 'expense');
        }
        try {
            DB::transaction(function () use ($data, $by, $slip) {
                $this->record(['ask' => true] + $data, $by, $slip); // every other check first
                throw new ExpenseRefusedException('This expense needs no approval. Save it.', 'expense');
            });
        } catch (ApprovalNeededException $e) {
            $keep = Arr::except($data, ['approver_username', 'approver_password', 'slip', 'ask', 'repeating_bill_id']) + ['repeating_bill_id' => isset($data['repeating_bill_id']) ? (int) $data['repeating_bill_id'] : null, 'slip_path' => $slip?->store("slips/{$data['branch_id']}/".now()->format('Y-m'), 'local') ?: null];

            return app(ApprovalService::class)->ask('expense', (int) $data['branch_id'], 'Expense: '.$e->userMessage(), $e->amount, $by, null, $keep);
        }

        return null;
    }

    public function cancel(Expense $expense, User $by, string $reason): Expense
    {
        return DB::transaction(function () use ($expense, $by, $reason) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            if ($expense->status === 'cancelled') {
                return $expense;
            }
            if ($expense->paidAmount() > 0) {
                throw new ExpenseRefusedException('This bill was already paid, in full or in part, so it cannot be cancelled.');
            }
            $this->gl->reverse($expense->journal, "{$expense->expense_number} cancelled: {$reason}", $by->id);
            $expense->update(['status' => 'cancelled', 'cancelled_by' => $by->id, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
            $this->audit->record('money.expense_cancelled', $expense, null, ['amount' => (float) $expense->total], $reason, $by->id, $expense->branch_id);

            return $expense;
        });
    }

    private function paidAccount(string $from, ?int $bank): ?GlAccount
    {
        return match ($from) {
            'till' => $this->cash->till(),
            'petty' => $this->cash->petty(),
            'owner' => GlAccount::where('account_code', Books::OWNER_LOAN)->firstOrFail(),
            'bank' => ($bank ? $this->cash->banksHere()->firstWhere('id', $bank) : $this->cash->banksHere()->first()) ?? throw new ExpenseRefusedException('Choose the bank account.', 'paid_account_id'),
            'later' => null,
        };
    }

    /** Somebody we still owe must be on the list of suppliers, so the debt can be followed. */
    private function supplier(?int $id, ?string $payee, bool $needed): ?Supplier
    {
        $found = $id ? Supplier::find($id) : ($payee ? Supplier::where('name', $payee)->first() : null);

        return $found ?? ($needed ? Supplier::create(['supplier_number' => $this->sequences->next('supplier'), 'name' => $payee, 'type' => 'local', 'payment_terms_days' => 0, 'is_active' => true,
            'notes' => 'Added from Expenses.']) : null);
    }
}
