<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Supplier;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who owed us, and whom we owed, at the end of any day. Worked out from the
 * control account itself, so the total is always the one on the balance sheet.
 * What was paid counts for the oldest invoice first.
 */
class BalancesAt
{
    /** @return array{rows:list<array{number:string,name:string,current:float,b30:float,b60:float,b90:float,total:float}>,totals:array<string,float>} */
    public function customers(string $day): array
    {
        return $this->aged(Books::DEBTORS, 'customer_id', Customer::class, 'customer_number', 1, $day);
    }

    public function suppliers(string $day): array
    {
        return $this->aged(Books::CREDITORS, 'supplier_id', Supplier::class, 'supplier_number', -1, $day);
    }

    private function aged(string $account, string $key, string $party, string $number, int $sign, string $day): array
    {
        $entries = DB::table('gl_journal_lines as l')->join('gl_journals as j', 'j.id', '=', 'l.journal_id')->join('gl_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.account_code', $account)->whereIn('j.status', ['posted', 'reversed'])->untilDay('j.journal_date', $day)
            ->groupBy('j.source_type', 'j.source_id')->selectRaw('j.source_type t, j.source_id i, MIN(j.journal_date) d, SUM(l.debit - l.credit) n')->get(); // an entry and its reversal are nothing together

        $open = $paid = [];
        $terms = $party::query()->withTrashed()->pluck('payment_terms_days', 'id');
        foreach ($entries->groupBy('t') as $type => $some) {
            $docs = $type !== '' && class_exists($type) ? $this->documents($type, $some->pluck('i')->filter()->all(), $key) : [];
            foreach ($some as $e) {
                $amount = round($sign * (float) $e->n, 2);
                if ($amount == 0.0) {
                    continue;
                }
                $doc = $docs[$e->i] ?? null;
                $who = (int) ($doc->{$key} ?? 0); // 0: an entry by hand, of nobody
                if ($amount < 0) {
                    $paid[$who] = round(($paid[$who] ?? 0) - $amount, 2);
                } else {
                    $due = $doc->due_date ?? null;
                    $open[$who][] = ['due' => $due ? Carbon::parse($due) : Carbon::parse($e->d)->addDays((int) ($terms[$who] ?? 0)), 'from' => (string) $e->d, 'amount' => $amount];
                }
            }
        }

        $names = $party::query()->withTrashed()->whereIn('id', array_unique([...array_keys($open), ...array_keys($paid)]))->get(['id', 'name', $number])->keyBy('id');
        $end = Carbon::parse($day);
        $rows = [];
        foreach (array_unique([...array_keys($open), ...array_keys($paid)]) as $who) {
            $row = ['number' => $names[$who]->{$number} ?? '', 'name' => $names[$who]->name ?? 'Entries by hand', 'current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0];
            $left = $paid[$who] ?? 0.0;
            foreach (collect($open[$who] ?? [])->sortBy('from') as $o) {
                $used = min($left, $o['amount']);
                $left = round($left - $used, 2);
                $late = (int) $o['due']->startOfDay()->diffInDays($end, false);
                $row[$late <= 0 ? 'current' : ($late <= 30 ? 'b30' : ($late <= 60 ? 'b60' : 'b90'))] += $o['amount'] - $used;
            }
            $row['current'] -= $left; // paid too much, or not for an invoice yet
            $row = array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $row);
            $row['total'] = round($row['current'] + $row['b30'] + $row['b60'] + $row['b90'], 2);
            if ($row['total'] != 0.0 || $row['b30'] + $row['b60'] + $row['b90'] > 0) {
                $rows[] = $row;
            }
        }
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return ['rows' => $rows, 'totals' => collect(['current', 'b30', 'b60', 'b90', 'total'])->mapWithKeys(fn ($k) => [$k => round(array_sum(array_column($rows, $k)), 2)])->all()];
    }

    /** @return array<int, object> */
    private function documents(string $type, array $ids, string $key): array
    {
        $table = (new $type)->getTable();
        $has = DB::getSchemaBuilder()->getColumnListing($table);
        if (! in_array($key, $has, true)) {
            return [];
        }
        $columns = ['id', $key, ...array_intersect(['due_date'], $has)];

        return collect($ids)->chunk(900)->flatMap(fn ($some) => DB::table($table)->whereIn('id', $some)->get($columns))->keyBy('id')->all();
    }
}
