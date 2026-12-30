<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\GlAccount;
use App\Models\GlYear;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What we planned, beside what really happened (7.14). */
class Budgets
{
    public function __construct(private readonly LedgerReportService $ledger, private readonly Companies $companies) {}

    /** The budget in use for the financial year of this day. */
    public function inUse(CarbonInterface|string $day, ?int $company = null): ?Budget
    {
        $year = $this->year($day, $company);

        return $year ? Budget::ofCompany($company)->where('in_use', true)->onDay('starts_on', $year->start_date)->first() : null;
    }

    public function year(CarbonInterface|string $day, ?int $company = null): ?GlYear
    {
        return GlYear::ofCompany($company)->untilDay('start_date', Carbon::parse($day))->fromDay('end_date', Carbon::parse($day))->first();
    }

    /** A new version, empty or a copy; it is the one in use from now on. */
    public function start(GlYear $year, string $name, User $by, ?Budget $copy = null): Budget
    {
        return DB::transaction(function () use ($year, $name, $by, $copy) {
            Budget::ofCompany($year->company_id)->onDay('starts_on', $year->start_date)->update(['in_use' => false]);
            $budget = Budget::create(['company_id' => $year->company_id, 'name' => $name, 'starts_on' => $year->start_date->toDateString(), 'in_use' => true, 'created_by' => $by->id]);
            if ($copy) {
                BudgetLine::insertUsing(['budget_id', 'branch_id', 'account_id', 'month', 'amount'], $copy->lines()->toBase()->selectRaw('?, branch_id, account_id, month, amount', [$budget->id]));
            }

            return $budget;
        });
    }

    /** @param array<int, array<string, float|string|null>> $amounts account => month => amount; only what is given changes */
    public function save(Budget $budget, ?int $branch, array $amounts): void
    {
        $months = $this->months($budget);
        $known = GlAccount::whereIn('type', ['revenue', 'expense'])->whereIn('id', array_keys($amounts))->pluck('id')->flip();
        DB::transaction(function () use ($budget, $branch, $amounts, $months, $known) {
            foreach ($amounts as $account => $byMonth) {
                foreach ($byMonth as $month => $amount) {
                    if (! isset($known[$account]) || ! in_array($month, $months, true)) {
                        continue;
                    }
                    $this->of($budget, $branch)->where('account_id', $account)->onDay('month', $month)->delete();
                    if (round((float) $amount, 2) != 0.0) {
                        BudgetLine::create(['budget_id' => $budget->id, 'branch_id' => $branch, 'account_id' => $account, 'month' => $month, 'amount' => round((float) $amount, 2)]);
                    }
                }
            }
        });
    }

    /** The real figures of the same months a year earlier, plus a percentage, in whole amounts. @return int accounts */
    public function fromLastYear(Budget $budget, ?int $branch, float $percent): int
    {
        $ids = GlAccount::pluck('id', 'account_code');
        $scope = $branch ?? ($this->companies->many() ? $this->companies->branches($budget->company_id ?? $this->companies->first()->id) : null);
        $amounts = [];
        foreach ($this->months($budget) as $month) {
            $then = Carbon::parse($month)->subYearNoOverflow();
            $real = $this->ledger->incomeStatement($then->toDateString(), $then->copy()->endOfMonth()->toDateString(), $scope);
            foreach ([...$real['revenue'], ...$real['expenses']] as $line) {
                $amounts[$ids[$line['account_code']]][$month] = round($line['amount'] * (1 + $percent / 100));
            }
        }
        $this->save($budget, $branch, $amounts);

        return count($amounts);
    }

    /** @return array<int, array<string, float>> account => month => amount */
    public function amounts(Budget $budget, ?int $branch): array
    {
        $out = [];
        foreach ($this->of($budget, $branch)->get() as $line) {
            $out[$line->account_id][$line->month->toDateString()] = (float) $line->amount;
        }

        return $out;
    }

    /**
     * Budget, real and difference by account. A part of a month counts by its days.
     * One branch: what was planned for that branch. When nothing was, the whole business, for who may see that.
     *
     * @return array{name:?string,whole:bool,rows:list<array{id:int,code:string,name:string,type:string,budget:float,real:float,difference:float,over:bool}>}
     */
    public function compare(string $from, string $to, int|array|null $branch, ?int $company = null): array
    {
        $budget = $this->inUse($from, $company);
        if (! $budget) {
            return ['name' => null, 'whole' => false, 'rows' => []];
        }
        $planned = [];
        $one = is_int($branch) ? $branch : null;
        if ($one && $budget->lines()->where('branch_id', $one)->doesntExist()) {
            if (! app(BranchContext::class)->mayTogether() && Branch::count() > 1) {
                return ['name' => null, 'whole' => false, 'rows' => []];
            }
            $one = null;
            $branch = $this->companies->many() ? $this->companies->branches($budget->company_id ?? $this->companies->first()->id) : null;
        }
        foreach ($budget->lines()->when($one, fn ($q) => $q->where('branch_id', $one))->fromDay('month', Carbon::parse($from)->startOfMonth())->untilDay('month', $to)->get() as $line) {
            $end = $line->month->copy()->endOfMonth();
            $first = max($from, $line->month->toDateString());
            $last = min($to, $end->toDateString());
            $share = $first > $last ? 0 : (Carbon::parse($first)->diffInDays(Carbon::parse($last)) + 1) / $end->day;
            $planned[$line->account_id] = ($planned[$line->account_id] ?? 0) + (float) $line->amount * $share;
        }
        $real = $this->ledger->incomeStatement($from, $to, $branch);
        $happened = collect([...$real['revenue'], ...$real['expenses']])->pluck('amount', 'account_code');
        $rows = GlAccount::whereIn('type', ['revenue', 'expense'])->orderBy('account_code')->get()->map(function (GlAccount $a) use ($planned, $happened) {
            [$plan, $was] = [round($planned[$a->id] ?? 0, 2), round((float) ($happened[$a->account_code] ?? 0), 2)];

            return ['id' => $a->id, 'code' => $a->account_code, 'name' => $a->plain(), 'type' => $a->type, 'budget' => $plan, 'real' => $was, 'difference' => round($was - $plan, 2),
                'over' => $a->type === 'expense' ? $was > $plan + 0.004 : $was < $plan - 0.004];
        })->filter(fn ($r) => $r['budget'] != 0.0 || $r['real'] != 0.0)->values()->all();

        return ['name' => $budget->name, 'whole' => $one === null, 'rows' => $rows];
    }

    /** For Money today: costs of this month against the plan. @return array{budget:float,real:float,over:list<array{name:string,by:float}>}|null */
    public function thisMonth(int|array|null $branch, ?int $company = null): ?array
    {
        $month = today()->startOfMonth();
        $rows = collect($this->compare($month->toDateString(), $month->copy()->endOfMonth()->toDateString(), $branch, $company)['rows'])->where('type', 'expense')->where('budget', '>', 0);

        return $rows->isEmpty() ? null : ['budget' => round($rows->sum('budget'), 2), 'real' => round($rows->sum('real'), 2),
            'over' => $rows->where('over', true)->sortByDesc('difference')->take(5)->map(fn ($r) => ['name' => $r['name'], 'by' => $r['difference']])->values()->all()];
    }

    /** @return list<string> the first day of each month */
    public function months(Budget $budget): array
    {
        return array_map(fn (int $i) => $budget->starts_on->copy()->addMonthsNoOverflow($i)->toDateString(), range(0, 11));
    }

    private function of(Budget $budget, ?int $branch)
    {
        return BudgetLine::where('budget_id', $budget->id)->when($branch, fn ($q) => $q->where('branch_id', $branch), fn ($q) => $q->whereNull('branch_id'));
    }
}
