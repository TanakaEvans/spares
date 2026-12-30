<?php

namespace App\Services;

use App\Exceptions\BooksRefusedException;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\StandingEntry;
use App\Models\StandingRun;
use App\Models\User;
use App\Support\Books;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Entries that come back every month, costs paid ahead, and bills still to come (7.14). */
class StandingEntries
{
    public function __construct(private readonly GlPostingService $gl, private readonly Assets $assets) {}

    /** @param array{kind:string,name:string,branch_id:int,department_id?:?int,account_id?:?int,amount?:?float,lines?:?array,first_month:string,months?:?int} $data */
    public function add(array $data, User $by): StandingEntry
    {
        $kind = $data['kind'];
        $lines = null;
        if ($kind === 'same') {
            $lines = array_map(fn ($l) => ['account' => (string) $l['account'], 'debit' => round((float) ($l['debit'] ?? 0), 2), 'credit' => round((float) ($l['credit'] ?? 0), 2), 'department' => $l['department'] ?? null], $data['lines'] ?? []);
            $amount = round(array_sum(array_column($lines, 'debit')), 2);
            if (count($lines) < 2 || $amount <= 0 || abs($amount - array_sum(array_column($lines, 'credit'))) > 0.004) {
                throw new BooksRefusedException('Debit and credit must be the same.', 'lines');
            }
            foreach ($lines as $l) {
                if (! GlAccount::where('account_code', $l['account'])->where('allow_direct_posting', true)->exists()) {
                    throw new BooksRefusedException("Account {$l['account']} is kept by the system itself. Choose another one.", 'lines');
                }
            }
        } else {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            if (! GlAccount::whereKey($data['account_id'] ?? 0)->where('type', 'expense')->where('allow_direct_posting', true)->exists()) {
                throw new BooksRefusedException('Choose what it is for.', 'account_id');
            }
            if ($kind === 'ahead' && (int) ($data['months'] ?? 0) < 2) {
                throw new BooksRefusedException('For how many months is it paid?', 'months');
            }
        }

        return DB::transaction(function () use ($data, $by, $kind, $lines, $amount) {
            $entry = StandingEntry::create(['kind' => $kind, 'name' => $data['name'], 'branch_id' => $data['branch_id'], 'department_id' => $data['department_id'] ?? null, 'account_id' => $kind === 'same' ? null : $data['account_id'], 'amount' => $amount, 'lines' => $lines,
                'first_month' => Carbon::parse($data['first_month'])->startOfMonth()->toDateString(), 'months' => $kind === 'to_come' ? 1 : ($data['months'] ?? null), 'is_active' => true, 'created_by' => $by->id]);
            if ($kind === 'ahead') { // out of the costs at once; each month takes its part back
                $entry->update(['journal_id' => $this->post($entry, $entry->first_month->isFuture() ? today() : $entry->first_month, "{$entry->name}: paid ahead", [['account' => Books::PREPAID, 'debit' => $amount], $this->cost($entry, credit: $amount)])->id]);
            }
            if ($kind === 'to_come') {
                $end = $entry->first_month->copy()->endOfMonth()->startOfDay();
                $entry->update(['journal_id' => $this->assets->monthEnd($end, $entry->branch_id, fn ($on) => $this->post($entry, $on, "{$entry->name}: bill still to come", [$this->cost($entry, debit: $amount), ['account' => Books::ACCRUED, 'credit' => $amount]]))->id]);
            }
            $this->run($entry, today());

            return $entry;
        });
    }

    /** Everything whose day has come. One that fails does not stop the others. @return int how many were posted */
    public function work(?CarbonInterface $day = null): int
    {
        $n = 0;
        foreach (StandingEntry::where('is_active', true)->with('runs')->orderBy('id')->get() as $entry) {
            try {
                $n += $this->run($entry, Carbon::parse($day ?? today()));
            } catch (Throwable $e) {
                Log::error('finance.standing_entry_failed', ['entry' => $entry->id, 'error' => $e->getMessage()]);
            }
        }

        return $n;
    }

    /** No more months. What was paid ahead and is not used yet becomes a cost now. */
    public function stop(StandingEntry $entry, User $by): void
    {
        DB::transaction(function () use ($entry, $by) {
            $entry = StandingEntry::lockForUpdate()->findOrFail($entry->id);
            if (! $entry->is_active) {
                return;
            }
            if ($entry->kind === 'to_come') {
                throw new BooksRefusedException('This one takes itself back on the first of the next month.');
            }
            $left = $entry->kind === 'ahead' ? round((float) $entry->amount - $this->used($entry), 2) : 0.0;
            if ($left > 0) {
                $this->post($entry, today(), "{$entry->name}: the rest", [$this->cost($entry, debit: $left), ['account' => Books::PREPAID, 'credit' => $left]], $by->id);
            }
            $entry->update(['is_active' => false]);
        });
    }

    public function used(StandingEntry $entry): float
    {
        return round((float) $entry->amount * $entry->runs()->count() / max(1, (int) $entry->months), 2);
    }

    private function run(StandingEntry $entry, Carbon $day): int
    {
        $n = 0;
        $done = $entry->runs()->pluck('month')->map(fn ($m) => $m->toDateString())->flip();
        if ($entry->kind === 'to_come') {
            $back = $entry->first_month->copy()->addMonthNoOverflow();
            if ($day->gte($back) && ! isset($done[$entry->first_month->toDateString()])) {
                $n += $this->once($entry, $entry->first_month, fn () => $this->gl->reverse($entry->journal, "{$entry->name}: the bill comes now", $entry->created_by));
            }
        } else {
            for ($month = $entry->first_month->copy(), $i = 1; $month->copy()->endOfMonth()->startOfDay()->lte($day) && ($entry->months === null || $i <= $entry->months); $month->addMonthNoOverflow(), $i++) {
                if (isset($done[$month->toDateString()])) {
                    continue;
                }
                $lines = $entry->lines;
                if ($entry->kind === 'ahead') {
                    $part = round(round((float) $entry->amount * $i / $entry->months, 2) - round((float) $entry->amount * ($i - 1) / $entry->months, 2), 2);
                    $lines = [$this->cost($entry, debit: $part), ['account' => Books::PREPAID, 'credit' => $part]];
                }
                $own = $month->copy();
                $n += $this->once($entry, $own, fn () => $this->assets->monthEnd($own, $entry->branch_id, fn ($on) => $this->post($entry, $on, "{$entry->name}: ".$own->format('F Y'), $lines)));
            }
        }
        if ($entry->months !== null && $entry->runs()->count() >= $entry->months) {
            $entry->update(['is_active' => false]);
        }

        return $n;
    }

    /** @param callable():GlJournal $post */
    private function once(StandingEntry $entry, CarbonInterface $month, callable $post): int
    {
        return DB::transaction(function () use ($entry, $month, $post) {
            if (StandingRun::insertOrIgnore(['standing_entry_id' => $entry->id, 'month' => $month->toDateString(), 'created_at' => now(), 'updated_at' => now()]) === 0) {
                return 0;
            }
            StandingRun::where('standing_entry_id', $entry->id)->onDay('month', $month)->update(['journal_id' => $post()->id]);

            return 1;
        });
    }

    private function post(StandingEntry $entry, CarbonInterface $on, string $words, array $lines, ?int $by = null): GlJournal
    {
        return $this->gl->post('standing', $on, $words, $lines, null, StandingEntry::class, $entry->id, $entry->branch_id, $by ?? $entry->created_by, shift: false);
    }

    private function cost(StandingEntry $entry, float $debit = 0, float $credit = 0): array
    {
        return ['account' => $entry->account_id, 'debit' => $debit, 'credit' => $credit, 'department' => $entry->department_id];
    }
}
