<?php

namespace App\Services;

use App\Models\Department;
use App\Models\GlAccount;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\SalesDocument;
use App\Support\Books;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which department a line in the books is of, and the result of each (7.14). */
class Departments
{
    public const WORK = ['counter' => 'Counter', 'workshop' => 'Workshop'];

    private const OF_WORKSHOP = [Books::LABOUR_SALES, Books::OUTSIDE_WORK];

    public function __construct(private readonly FeatureService $features) {}

    /** @return Collection<int, array{id:int,name:string,branch_id:int}> for the forms; empty = not used */
    public function choices(): Collection
    {
        return $this->features->enabled('money.departments')
            ? Department::where('status', 'active')->whereIn('branch_id', app(BranchContext::class)->choices()->pluck('id'))->orderBy('name')->get(['id', 'name', 'branch_id'])->toBase() : collect();
    }

    /**
     * Fills in the department where nobody chose one. Only income and costs have one.
     *
     * @param  list<array<string,mixed>>  $lines
     * @return list<array<string,mixed>>
     */
    public function fill(array $lines, string $journalType, ?string $source, ?int $id, ?int $branch): array
    {
        $empty = array_filter($lines, fn ($l) => $l['department_id'] === null);
        if ($empty === [] || ! $branch || ! $this->features->enabled('money.departments')) {
            return $lines;
        }
        $of = Department::where('branch_id', $branch)->where('status', 'active')->whereNotNull('work')->orderBy('id')->get()->unique('work')->pluck('id', 'work');
        if ($of->isEmpty()) {
            return $lines;
        }
        $accounts = GlAccount::whereIn('id', array_column($empty, 'account_id'))->whereIn('type', ['revenue', 'expense'])->pluck('account_code', 'id');
        $workshop = in_array($source, [JobCard::class, JobCardPart::class], true) || ($source === SalesDocument::class && JobCard::where('sales_document_id', $id)->exists());
        foreach ($lines as &$line) {
            $code = $accounts[$line['account_id']] ?? null;
            if ($code === null || $line['department_id'] !== null) {
                continue;
            }
            $work = $workshop || in_array($code, self::OF_WORKSHOP, true) ? 'workshop' : ($journalType === 'sales' ? 'counter' : null);
            $line['department_id'] = $work ? ($of[$work] ?? null) : null;
        }

        return $lines;
    }

    /**
     * Income, costs and result of each department; '' is what has none.
     *
     * @return array{columns:list<string>,rows:list<array{code:string,name:string,type:string,amounts:array<string,float>,total:float}>}
     */
    public function report(string $from, string $to, int|array|null $branch): array
    {
        $sums = DB::table('gl_journals as j')->join('gl_journal_lines as l', 'l.journal_id', '=', 'j.id')->join('gl_accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('departments as d', 'd.id', '=', 'l.department_id')
            ->whereIn('j.status', ['posted', 'reversed'])->whereIn('a.type', ['revenue', 'expense'])->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $to)
            ->tap(fn ($q) => Companies::within($q, 'j.branch_id', $branch))
            ->groupBy('a.account_code', 'a.name', 'a.type', 'd.name')->orderBy('a.account_code')->selectRaw('a.account_code as code, a.name, a.type, d.name as department, SUM(l.credit - l.debit) as n')->get();
        $rows = $sums->groupBy('code')->map(function (Collection $of) {
            $sign = $of[0]->type === 'revenue' ? 1 : -1;
            $amounts = $of->mapWithKeys(fn ($r) => [(string) $r->department => round($sign * (float) $r->n, 2)])->all();

            return ['code' => $of[0]->code, 'name' => $of[0]->name, 'type' => $of[0]->type, 'amounts' => $amounts, 'total' => round(array_sum($amounts), 2)];
        })->filter(fn ($r) => array_filter($r['amounts'], fn ($n) => abs($n) >= 0.005) !== [])->values()->all();

        return ['columns' => $sums->pluck('department')->map(fn ($d) => (string) $d)->unique()->sortBy(fn ($d) => $d === '' ? '~' : mb_strtolower($d))->values()->all(), 'rows' => $rows];
    }
}
