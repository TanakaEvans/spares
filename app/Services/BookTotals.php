<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What every account moved on every day, added up once at night, so that a report over years does not read
 * millions of lines (docs/operations/speed-and-size.md). The lines stay the truth: a day that is not added up,
 * always today and yesterday, is read from the lines. Whoever posts into an older day takes that day's total
 * away again (forget), and System check proves that totals and lines are the same.
 */
class BookTotals
{
    /** Today and yesterday are never added up: something may still be on its way into them. */
    private const LIVE_DAYS = 2;

    /**
     * Debit, credit and foreign money by account. Null: no limit on that side.
     *
     * @param  list<int>|null  $accounts
     * @return array<int, array{debit:float,credit:float,fc:float}>
     */
    public function sums(?string $from, ?string $to, int|array|null $branchId = null, ?array $accounts = null): array
    {
        $within = fn ($q, string $column) => $q->when($from, fn ($x) => $x->fromDay($column, $from))->when($to, fn ($x) => $x->untilDay($column, $to));
        $days = $within(DB::table('gl_days')->whereNotNull('summed_at'), 'day')->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all();

        $rows = $this->lines($branchId, $accounts)->where(fn ($q) => $this->outside($q, $days, $from, $to))->groupBy('l.account_id')->get();
        if ($days !== []) {
            $rows = $rows->concat($within(DB::table('gl_day_totals as t')->join('gl_days as d', 'd.day', '=', 't.day')->whereNotNull('d.summed_at'), 't.day')
                ->when($branchId, fn ($q) => $q->whereIn('t.branch_id', (array) $branchId))->when($accounts, fn ($q) => $q->whereIn('t.account_id', $accounts))
                ->groupBy('t.account_id')->selectRaw('t.account_id, SUM(t.debit) as debit, SUM(t.credit) as credit, SUM(t.amount_fc) as fc')->get());
        }
        $sums = [];
        foreach ($rows as $r) {
            $have = $sums[$r->account_id] ?? ['debit' => 0.0, 'credit' => 0.0, 'fc' => 0.0];
            $sums[$r->account_id] = ['debit' => round($have['debit'] + (float) $r->debit, 2), 'credit' => round($have['credit'] + (float) $r->credit, 2), 'fc' => round($have['fc'] + (float) $r->fc, 2)];
        }

        return $sums;
    }

    /** Something is posted on this day: its total is no longer right. Call it inside the transaction, before the lines. */
    public function forget(DateTimeInterface|string $day): void
    {
        $day = Carbon::parse($day)->toDateString();
        if ($day <= $this->last()) {
            DB::table('gl_days')->where('day', $day)->update(['summed_at' => null]);
        }
    }

    /** Adds up every day that is not. Returns how many. */
    public function build(): int
    {
        $first = DB::table('gl_journals')->min('journal_date');
        if ($first === null) {
            return 0;
        }
        $done = DB::table('gl_days')->whereNotNull('summed_at')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $todo = [];
        for ($day = Carbon::parse($first)->startOfDay(); $day->toDateString() <= $this->last(); $day->addDay()) {
            if (! isset($done[$day->toDateString()])) {
                $todo[] = $day->toDateString();
            }
        }
        foreach (array_chunk($todo, 10) as $days) {
            DB::table('gl_days')->insertOrIgnore(array_map(fn ($d) => ['day' => $d], $days));
            DB::transaction(function () use ($days) {
                // An entry that is being posted into one of these days holds its row: wait for it.
                DB::table('gl_days')->whereIn('day', $days)->orderBy('day')->lockForUpdate()->get();
                DB::table('gl_day_totals')->whereIn('day', $days)->delete();
                DB::table('gl_day_totals')->insertUsing(['day', 'branch_id', 'account_id', 'debit', 'credit', 'amount_fc'], $this->perDay()
                    ->where(fn ($q) => $this->on($q, $days)));
                DB::table('gl_days')->whereIn('day', $days)->update(['summed_at' => now()]);
            });
        }

        return count($todo);
    }

    /** Days on which a total is not the same as the lines. @return list<string> */
    public function wrong(): array
    {
        $key = fn ($r) => substr((string) $r->day, 0, 10)."|{$r->branch_id}|{$r->account_id}";
        $value = fn ($r) => sprintf('%.2f|%.2f|%.2f', $r->debit, $r->credit, $r->amount_fc);
        $wrong = [];
        // A month at a time, whatever its size: only totals come to us, never the lines.
        foreach (DB::table('gl_days')->whereNotNull('summed_at')->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->chunk(31) as $days) {
            $days = $days->values()->all();
            $kept = DB::table('gl_day_totals')->whereIn('day', $days)->get()->mapWithKeys(fn ($r) => [$key($r) => $value($r)])->all();
            $true = $this->perDay()->where(fn ($q) => $this->on($q, $days))->get()->mapWithKeys(fn ($r) => [$key($r) => $value($r)])->all();
            foreach (array_keys(array_diff_assoc($kept, $true) + array_diff_assoc($true, $kept)) as $k) {
                $wrong[] = substr($k, 0, 10);
            }
        }

        return array_values(array_unique($wrong));
    }

    /** Take totals away, so that the lines count until the next night. */
    public function drop(array $days): void
    {
        foreach (array_chunk($days, 500) as $some) {
            DB::table('gl_days')->whereIn('day', $some)->update(['summed_at' => null]);
        }
    }

    private function last(): string
    {
        return today()->subDays(self::LIVE_DAYS)->toDateString();
    }

    private function lines(int|array|null $branchId = null, ?array $accounts = null)
    {
        return DB::table('gl_journals as j')->join('gl_journal_lines as l', 'l.journal_id', '=', 'j.id')
            ->whereIn('j.status', ['posted', 'reversed']) // a reversed journal and its reversal cancel out only when both count
            ->tap(fn ($q) => Companies::within($q, 'j.branch_id', $branchId))->when($accounts, fn ($q) => $q->whereIn('l.account_id', $accounts))
            ->selectRaw('l.account_id, SUM(l.debit) as debit, SUM(l.credit) as credit, SUM(l.amount_fc) as fc');
    }

    private function perDay()
    {
        return DB::table('gl_journals as j')->join('gl_journal_lines as l', 'l.journal_id', '=', 'j.id')->whereIn('j.status', ['posted', 'reversed'])
            ->groupByRaw('DATE(j.journal_date), COALESCE(j.branch_id, 0), l.account_id')
            ->selectRaw('DATE(j.journal_date) as day, COALESCE(j.branch_id, 0) as branch_id, l.account_id, SUM(l.debit) as debit, SUM(l.credit) as credit, COALESCE(SUM(l.amount_fc), 0) as amount_fc');
    }

    /** Only these days, as ranges, so that the index on the date is used. */
    private function on($q, array $days): void
    {
        foreach ($this->ranges($days) as [$a, $b]) {
            $q->orWhere(fn ($x) => $x->fromDay('j.journal_date', $a)->untilDay('j.journal_date', $b));
        }
    }

    /** Every day from … to … but these. */
    private function outside($q, array $days, ?string $from, ?string $to): void
    {
        $next = $from;
        foreach ($this->ranges($days) as [$a, $b]) {
            if ($next === null || $next < $a) {
                $q->orWhere(fn ($x) => $x->when($next, fn ($y) => $y->fromDay('j.journal_date', $next))->beforeDay('j.journal_date', $a));
            }
            $next = Carbon::parse($b)->addDay()->toDateString();
        }
        if ($to === null || $next === null || $next <= $to) {
            $q->orWhere(fn ($x) => $x->whereNotNull('j.journal_date')->when($next, fn ($y) => $y->fromDay('j.journal_date', $next))->when($to, fn ($y) => $y->untilDay('j.journal_date', $to)));
        } elseif ($q->wheres === [] || $q->wheres === null) {
            $q->whereRaw('1 = 0'); // every day is added up
        }
    }

    /** @param  list<string>  $days  in order. @return list<array{string,string}> first and last day of each run without a gap */
    private function ranges(array $days): array
    {
        $ranges = [];
        foreach ($days as $day) {
            $last = array_key_last($ranges);
            if ($last !== null && date('Y-m-d', strtotime($ranges[$last][1].' +1 day')) === $day) {
                $ranges[$last][1] = $day;
            } else {
                $ranges[] = [$day, $day];
            }
        }

        return $ranges;
    }
}
