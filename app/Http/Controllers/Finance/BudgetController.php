<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\GlAccount;
use App\Models\GlYear;
use App\Services\BranchContext;
use App\Services\Budgets;
use App\Services\Companies;
use App\Support\ListExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Budget (docs/modules/07-finance-accounts/7.14-finance-depth.md). */
class BudgetController extends Controller
{
    public function __construct(private readonly Budgets $budgets, private readonly Companies $companies) {}

    public function index(Request $request, BranchContext $branches): Response
    {
        $company = $this->companies->onScreen()?->id;
        $years = GlYear::ofCompany($company)->orderByDesc('start_date')->get();
        $year = $years->firstWhere('id', $request->integer('year')) ?? $this->budgets->year(today(), $company) ?? $years->first();
        $versions = $year ? Budget::ofCompany($company)->onDay('starts_on', $year->start_date)->orderByDesc('id')->get() : collect();
        $budget = $versions->firstWhere('id', $request->integer('budget')) ?? $versions->firstWhere('in_use', true);
        $choices = $branches->choices();
        $branch = $choices->contains('id', $request->integer('branch')) ? $request->integer('branch') : null;

        return Inertia::render('Finance/Budget', [
            'years' => $years->map->only('id', 'name'), 'year' => $year?->only('id', 'name'), 'versions' => $versions->map->only('id', 'name', 'in_use')->values(), 'budget' => $budget?->only('id', 'name', 'in_use'),
            'months' => $budget ? $this->budgets->months($budget) : [], 'amounts' => $budget ? (object) $this->budgets->amounts($budget, $branch) : (object) [],
            'accounts' => GlAccount::active()->whereIn('type', ['revenue', 'expense'])->orderBy('account_code')->get()->map(fn (GlAccount $a) => ['id' => $a->id, 'name' => $a->plain(), 'type' => $a->type]),
            'branches' => $choices, 'branch' => $branch,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['year_id' => ['required', 'exists:gl_years,id'], 'name' => ['required', 'string', 'max:80'], 'copy_id' => ['nullable', 'exists:budgets,id']]);
        $year = $this->mine(GlYear::class, (int) $data['year_id']);
        $this->budgets->start($year, $data['name'], $request->user(), isset($data['copy_id']) ? $this->mine(Budget::class, (int) $data['copy_id']) : null);

        return redirect()->route('finance.budgets.index', ['year' => $year->id])->with('success', "{$data['name']} is the budget in use now.");
    }

    public function update(Request $request, int $budget): RedirectResponse
    {
        $budget = $this->inUse($budget);
        $data = $request->validate(['branch_id' => ['nullable', 'exists:branches,id'], 'amounts' => ['required', 'array', 'max:500'], 'amounts.*' => ['array', 'max:12'], 'amounts.*.*' => ['nullable', 'numeric', 'between:-9999999999,9999999999']]);
        $this->budgets->save($budget, isset($data['branch_id']) ? (int) $data['branch_id'] : null, $data['amounts']);

        return back()->with('success', 'Saved.');
    }

    public function fill(Request $request, int $budget): RedirectResponse
    {
        $budget = $this->inUse($budget);
        $data = $request->validate(['branch_id' => ['nullable', 'exists:branches,id'], 'percent' => ['required', 'numeric', 'between:-90,500']]);
        $n = $this->budgets->fromLastYear($budget, isset($data['branch_id']) ? (int) $data['branch_id'] : null, (float) $data['percent']);

        return back()->with($n ? 'success' : 'warning', $n ? "Filled in for {$n} accounts." : 'There are no figures of the year before.');
    }

    /** Budget and real, for the days that were chosen. */
    public function compare(Request $request, BranchContext $branches): Response|HttpResponse
    {
        $from = $request->date('from')?->toDateString() ?? today()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? today()->endOfMonth()->toDateString();
        $found = $this->budgets->compare($from, max($from, $to), $branches->seen($request), $this->companies->onScreen()?->id);
        if (in_array($request->query('format'), ['csv', 'pdf'], true)) {
            $n = fn (float $v) => number_format($v, 2, '.', '');

            return ListExport::respond($request, 'budget-and-real', "Budget and real, {$from} to {$to}", ['Account', 'Name', 'Budget', 'Real', 'Difference'], collect($found['rows'])->map(fn ($r) => [$r['code'], $r['name'], $n($r['budget']), $n($r['real']), $n($r['difference'])]));
        }

        return Inertia::render('Finance/Reports/Budget', $found + ['filters' => ['from' => $from, 'to' => $to], 'manyBranches' => $branches->choices()->count() > 1]);
    }

    private function inUse(int $id): Budget
    {
        $budget = $this->mine(Budget::class, $id);
        abort_unless($budget->in_use, 422, 'An old version cannot be changed. Make a new version from it.');

        return $budget;
    }

    private function mine(string $model, int $id): Budget|GlYear
    {
        return $model::ofCompany($this->companies->onScreen()?->id)->findOrFail($id);
    }
}
