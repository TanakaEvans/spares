<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardDeposit;
use App\Support\Books;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Money paid before the job is done: held for the customer (account 2320) until the invoice takes it. */
class JobDepositService
{
    public function __construct(private readonly GlPostingService $gl, private readonly PayWayService $ways, private readonly CashPlaces $places) {}

    /** @param  list<array>  $payments  as at the till; gives back what is held for them */
    public function take(JobCard $job, array $payments, ?int $userId): float
    {
        if (! $job->customer_id || in_array($job->status, JobCard::OVER, true)) {
            throw new WorkshopException($job->customer_id ? 'This job is already finished.' : 'Choose the customer first.', 'deposit');
        }
        if ($payments === [] || array_diff(array_column($payments, 'method'), ['cash', 'card', 'eft'])) {
            throw new WorkshopException('Choose how the deposit is paid.', 'deposit');
        }

        return DB::transaction(fn () => round(array_sum(array_map(fn ($row) => $this->hold($job, $row, $userId), $this->ways->read($payments, $job->branch_id))), 2));
    }

    private function hold(JobCard $job, array $row, ?int $userId): float
    {
        $deposit = JobCardDeposit::create(array_intersect_key($this->ways->columns($row), array_flip(['amount', 'method', 'reference', 'pay_way_id', 'currency', 'exchange_rate', 'amount_fc']))
            + ['job_card_id' => $job->id, 'branch_id' => $job->branch_id, 'state' => 'held', 'received_by' => $userId]);
        $words = "Deposit for job {$job->job_number}";
        $journal = $this->gl->post(journalType: 'sales', date: now(), description: $words, lines: [...$this->ways->ledger([$row], $words, $words),
            ['account' => Books::ORDER_DEPOSITS, 'debit' => 0, 'credit' => (float) $deposit->amount, 'description' => $words]],
            reference: $job->job_number, sourceType: JobCard::class, sourceId: $job->id, branch: $job->branch_id, userId: $userId, fromSubLedger: true);
        $deposit->update(['gl_journal_id' => $journal->id]);

        return (float) $deposit->amount;
    }

    /** The same money goes back the way it came. */
    public function giveBack(JobCardDeposit $deposit, ?int $userId): void
    {
        DB::transaction(function () use ($deposit, $userId) {
            $deposit = JobCardDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            if ($deposit->state !== 'held') {
                throw new WorkshopException('This deposit is used or given back already.', 'deposit');
            }
            if ($deposit->method === 'cash') {
                $this->places->assertEnough($deposit->way?->account ?? $this->places->till(), $deposit->branch_id, (float) ($deposit->currency ? $deposit->amount_fc : $deposit->amount));
            }
            $this->gl->reverse($deposit->journal, "Deposit for job {$deposit->jobCard->job_number} given back", $userId);
            $deposit->update(['state' => 'given_back', 'given_back_on' => now()->toDateString()]);
        });
    }

    public function held(JobCard $job): float
    {
        return round((float) JobCardDeposit::where('job_card_id', $job->id)->where('state', 'held')->sum('amount'), 2);
    }

    /** As a payment on the invoice. */
    public function asPayment(JobCard $job): array
    {
        return ($held = $this->held($job)) > 0 ? [['method' => SpecialOrderService::PAID_BEFORE, 'amount' => $held, 'reference' => $job->job_number]] : [];
    }

    public function used(JobCard $job): void
    {
        JobCardDeposit::where('job_card_id', $job->id)->where('state', 'held')->update(['state' => 'used']);
    }

    /** Rows for the cash-up: what came in, and what went back as a minus. */
    public static function ofDay(string $date, int|array|null $branch): Collection
    {
        $cols = ['method', 'amount', 'received_by', 'pay_way_id', 'currency', 'amount_fc'];
        $all = fn () => JobCardDeposit::when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch));

        return $all()->onDay('created_at', $date)->get($cols)
            ->concat($all()->where('state', 'given_back')->onDay('given_back_on', $date)->get($cols)
                ->each(fn (JobCardDeposit $d) => $d->forceFill(['amount' => -$d->amount, 'amount_fc' => $d->amount_fc === null ? null : -$d->amount_fc])));
    }

    /** What came in on these days, less what went back. */
    public static function taken($from, $to, int|array|null $branch): float
    {
        $all = fn () => JobCardDeposit::when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch));

        return round((float) $all()->fromDay('created_at', $from)->untilDay('created_at', $to)->sum('amount')
            - (float) $all()->where('state', 'given_back')->fromDay('given_back_on', $from)->untilDay('given_back_on', $to)->sum('amount'), 2);
    }
}
