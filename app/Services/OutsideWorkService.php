<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\User;
use App\Support\Books;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Machining, wheel alignment or towing by another business. The line on the job is
 * ordinary labour with a name on it; their bill is an ordinary expense, so what we
 * owe, the VAT and the books need nothing of their own.
 */
class OutsideWorkService
{
    public function __construct(private readonly JobCardService $jobs, private readonly ExpenseService $expenses) {}

    /** @param array{description:string, outside_by:string, cost?:?float, price:float, ask?:bool, supplier_id?:?int} $data */
    public function add(JobCard $job, array $data): JobCardLabour
    {
        $this->jobs->addLabour($job, ['description' => $data['description'], 'hours' => 1, 'rate' => $data['price'], 'outside_by' => trim($data['outside_by']), 'supplier_id' => $data['supplier_id'] ?? null, 'cost' => $data['cost'] ?? 0, 'ask' => $data['ask'] ?? false]);

        return $job->allLabours()->latest('id')->firstOrFail();
    }

    /**
     * Their bill came: it is paid now, or stands in Whom we owe.
     *
     * @param  array{total:float, with_vat?:bool, paid_from:string, reference?:?string, approver_username?:?string, approver_password?:?string}  $data
     */
    public function bill(JobCardLabour $line, array $data, User $by, ?UploadedFile $slip = null): Expense
    {
        return DB::transaction(function () use ($line, $data, $by, $slip) {
            $line = JobCardLabour::lockForUpdate()->with('jobCard', 'expense')->findOrFail($line->id);
            if (! $line->outside_by) {
                throw new WorkshopException('Our own mechanics do this work.', 'bill');
            }
            if (! $line->approved) {
                throw new WorkshopException('The customer has not said yes to this work.', 'bill');
            }
            if ($line->billCame()) {
                throw new WorkshopException("Their bill is written down already: {$line->expense->expense_number}.", 'bill');
            }
            $total = round((float) $data['total'], 2);
            $expense = $this->expenses->record([
                'branch_id' => $line->jobCard->branch_id, 'expense_date' => today()->toDateString(), 'gl_account_id' => GlAccount::where('account_code', Books::OUTSIDE_WORK)->firstOrFail()->id, 'total' => $total,
                'vat_amount' => ($data['with_vat'] ?? false) ? $this->expenses->vatIn($total) : 0, 'paid_from' => $data['paid_from'], 'payee' => $line->outside_by, 'reference' => $data['reference'] ?? null,
                'note' => mb_substr("{$line->jobCard->job_number}: {$line->description}", 0, 1000), 'approver_username' => $data['approver_username'] ?? null, 'approver_password' => $data['approver_password'] ?? null,
            ], $by, $slip);
            $line->update(['expense_id' => $expense->id, 'cost' => $expense->amount_excl]);

            return $expense;
        });
    }
}
