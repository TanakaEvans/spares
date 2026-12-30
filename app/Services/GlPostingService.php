<?php

namespace App\Services;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\ControlAccountPostingException;
use App\Exceptions\NoOpenPeriodException;
use App\Exceptions\UnbalancedJournalException;
use App\Models\Branch;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\GlPeriod;
use App\Models\TillShift;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GlPostingService
{
    public function __construct(private readonly NumberSequenceService $sequences, private readonly BookTotals $totals) {}

    /**
     * Post a balanced journal atomically. The ONLY write path into the GL.
     *
     * $lines: [['account' => 'code'|GlAccount|id, 'debit' => x, 'credit' => y,
     *           'description' => ?, 'reference' => ?, 'fc' => ?, 'department' => ?], …]
     * `fc`: the same amount in the account's own currency (a till with ZiG); without it only the value changes.
     * `department`: an id, or 0 for none; without it the system fills it in (Departments).
     *
     * @param  bool  $fromSubLedger  true when posting on behalf of a sub-ledger
     *                               (AR/AP/inventory) — control accounts allowed.
     * @param  TillShift|bool  $shift  whose drawer: true = the open shift of this person, cash coming in
     *                                 needs one; false = the same, but it may be missing; or that shift.
     */
    public function post(
        string $journalType,
        CarbonInterface|string $date,
        string $description,
        array $lines,
        ?string $reference = null,
        ?string $sourceType = null,
        ?int $sourceId = null,
        Branch|int|null $branch = null,
        ?int $userId = null,
        bool $fromSubLedger = false,
        TillShift|bool $shift = true,
    ): GlJournal {
        $date = Carbon::parse($date);
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        $period = $this->openPeriodFor($date, $branchId);
        $resolved = $this->resolveLines($lines, $fromSubLedger);
        $this->assertBalanced($resolved);
        $resolved = array_map(fn ($l) => ['department_id' => $l['department_id'] ?: null] + $l, app(Departments::class)->fill($resolved, $journalType, $sourceType, $sourceId, $branchId));

        return DB::transaction(function () use ($journalType, $date, $description, $reference, $sourceType, $sourceId, $branchId, $userId, $period, $resolved, $shift) {
            $this->totals->forget($date);
            // Entries of these types move the safe or the books, never somebody's drawer.
            $drawer = $shift instanceof TillShift ? $shift->id : (in_array($journalType, ['cash', 'manual', 'opening', 'bank', 'asset', 'standing'], true) ? null : app(TillShiftService::class)->forEntry($branchId, $userId, $resolved, $shift));
            $journal = GlJournal::create([
                'journal_number' => $this->sequences->next('journal', $branchId),
                'journal_type' => $journalType,
                'period_id' => $period->id,
                'branch_id' => $branchId,
                'journal_date' => $date->toDateString(),
                'description' => $description,
                'reference' => $reference,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'status' => 'posted',
                'posted_by' => $userId,
                'posted_at' => now(),
                'till_shift_id' => $drawer,
            ]);

            foreach ($resolved as $line) {
                $journal->lines()->create($line);
            }

            return $journal;
        });
    }

    /**
     * Reverse a posted journal by creating an equal-and-opposite journal.
     * Never edits or deletes the original.
     */
    public function reverse(GlJournal $journal, ?string $reason = null, ?int $userId = null): GlJournal
    {
        if ($journal->status === 'reversed') {
            throw new InvalidArgumentException("Journal {$journal->journal_number} is already reversed.");
        }

        return DB::transaction(function () use ($journal, $reason, $userId) {
            $reversal = $this->post(
                journalType: $journal->journal_type,
                date: now(),
                description: 'REVERSAL: '.($reason ?: $journal->description),
                lines: $journal->lines->map(fn ($l) => [
                    'account' => $l->account_id,
                    'debit' => (float) $l->credit,
                    'credit' => (float) $l->debit,
                    'description' => $l->description,
                    'fc' => $l->amount_fc === null ? null : (float) $l->amount_fc,
                    'department' => $l->department_id ?? 0,
                ])->all(),
                reference: $journal->journal_number,
                sourceType: $journal->source_type,
                sourceId: $journal->source_id,
                branch: $journal->branch_id,
                userId: $userId,
                fromSubLedger: true, // reversal mirrors original lines incl. control accounts
                shift: false,
            );

            $journal->update([
                'status' => 'reversed',
                'reversed_by' => $userId,
                'reversing_journal_id' => $reversal->id,
            ]);

            return $reversal;
        });
    }

    /** @param  int|null  $branchId  one branch's part of it; null = the whole business */
    public function accountBalance(GlAccount|string $account, int|array|null $branchId = null, ?string $to = null): float
    {
        $account = $this->resolveAccount($account);

        $sums = $this->totals->sums(null, $to, $branchId, [$account->id])[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
        $net = round($sums['debit'] - $sums['credit'], 2);

        return $account->normal_balance === 'debit' ? $net : -$net;
    }

    /** What is really there, in the account's own currency. */
    public function foreignBalance(GlAccount $account, int|array|null $branchId = null, ?string $to = null): float
    {
        return $this->totals->sums(null, $to, $branchId, [$account->id])[$account->id]['fc'] ?? 0.0;
    }

    public function openPeriodFor(CarbonInterface|string $date, ?int $branchId = null): GlPeriod
    {
        $date = Carbon::parse($date);

        $period = app(FinancialYearService::class)->periodFor($date, app(Companies::class)->idOf($branchId));

        if ($period === null) {
            throw new NoOpenPeriodException($date->toDateString());
        }

        if (! $period->isOpen()) {
            throw new ClosedPeriodException($period->name, $date->toDateString());
        }

        return $period;
    }

    private function resolveLines(array $lines, bool $fromSubLedger): array
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal needs at least two lines.');
        }

        return array_map(function (array $line) use ($fromSubLedger) {
            $account = $this->resolveAccount($line['account']);

            if (! $account->allow_direct_posting && ! $fromSubLedger) {
                throw new ControlAccountPostingException($account->account_code);
            }

            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);

            if ($debit < 0 || $credit < 0) {
                throw new InvalidArgumentException('Journal amounts cannot be negative — swap the side instead.');
            }
            if (($debit > 0) === ($credit > 0)) {
                throw new InvalidArgumentException('Each journal line must be either a debit or a credit.');
            }

            return [
                'account_id' => $account->id,
                'description' => $line['description'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'reference' => $line['reference'] ?? null,
                'department_id' => $line['department'] ?? null,
                'amount_fc' => isset($line['fc']) && $account->currency ? round(abs((float) $line['fc']) * ($debit > 0 ? 1 : -1), 2) : null,
            ];
        }, $lines);
    }

    private function assertBalanced(array $resolved): void
    {
        $debits = round(array_sum(array_column($resolved, 'debit')), 2);
        $credits = round(array_sum(array_column($resolved, 'credit')), 2);

        if ($debits !== $credits) {
            throw new UnbalancedJournalException($debits, $credits);
        }
    }

    private function resolveAccount(GlAccount|string|int $account): GlAccount
    {
        if ($account instanceof GlAccount) {
            return $account;
        }

        $model = is_int($account)
            ? GlAccount::find($account)
            : GlAccount::where('account_code', $account)->first();

        if ($model === null) {
            throw new InvalidArgumentException("Unknown ledger account [{$account}].");
        }

        return $model;
    }
}
