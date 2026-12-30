<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\Budgets;
use App\Services\Companies;
use App\Services\FeatureService;
use App\Services\MoneyTodayService;
use App\Support\ListExport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class MoneyTodayController extends Controller
{
    public function show(Request $request, MoneyTodayService $money, BranchContext $branches): Response
    {
        return Inertia::render('Finance/Today', $money->for($request->user(), $branches->seen()) + ['monthName' => now()->format('F'), 'monthStart' => today()->startOfMonth()->toDateString(), 'today' => today()->toDateString(),
            'budget' => app(FeatureService::class)->enabled('money.budgets') && $request->user()->mayUse('finance.reports.budget') ? app(Budgets::class)->thisMonth($branches->seen(), app(Companies::class)->onScreen()?->id) : null]);
    }

    /** Where the money went: every kind of expense, compared. */
    public function expenses(Request $request, MoneyTodayService $money, BranchContext $branches): Response|HttpResponse
    {
        $asked = (string) $request->query('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $asked) ? Carbon::parse("{$asked}-01") : today()->startOfMonth();
        $report = $money->kinds($month, $branches->seen());
        if (in_array($request->query('format'), ['csv', 'pdf'], true)) {
            return ListExport::respond($request, 'where-the-money-went', 'Where the money went, '.$month->format('F Y'),
                ['For', $month->format('F Y'), $month->copy()->subMonthNoOverflow()->format('F Y'), $month->copy()->subYearNoOverflow()->format('F Y')],
                collect($report['rows'])->map(fn ($r) => [$r['label'], ...array_map(fn ($k) => number_format($r[$k], 2, '.', ''), ['month', 'before', 'year'])]));
        }

        return Inertia::render('Finance/Reports/Expenses', $report + ['month' => $month->format('Y-m'), 'names' => ['month' => $month->format('F Y'), 'before' => $month->copy()->subMonthNoOverflow()->format('F Y'), 'year' => $month->copy()->subYearNoOverflow()->format('F Y')],
            'from' => $month->toDateString(), 'to' => $month->copy()->endOfMonth()->toDateString()]);
    }
}
