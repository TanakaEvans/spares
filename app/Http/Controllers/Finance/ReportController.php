<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\Departments;
use App\Services\LedgerReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(private readonly LedgerReportService $reports) {}

    public function trialBalance(Request $request): Response
    {
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $branchId = app(BranchContext::class)->seen($request);

        return Inertia::render('Finance/Reports/TrialBalance', [
            'report' => $this->reports->trialBalance($to, $branchId),
            'filters' => ['to' => $to, 'branch_id' => is_int($branchId) ? $branchId : null],
            'branches' => $this->branches(),
        ]);
    }

    public function incomeStatement(Request $request): Response
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $branchId = app(BranchContext::class)->seen($request);

        return Inertia::render('Finance/Reports/IncomeStatement', [
            'report' => $this->reports->incomeStatement($from, $to, $branchId),
            'filters' => ['from' => $from, 'to' => $to, 'branch_id' => is_int($branchId) ? $branchId : null],
            'branches' => $this->branches(),
        ]);
    }

    public function balanceSheet(Request $request): Response
    {
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $branchId = app(BranchContext::class)->seen($request);

        return Inertia::render('Finance/Reports/BalanceSheet', [
            'report' => $this->reports->balanceSheet($to, $branchId),
            'filters' => ['to' => $to, 'branch_id' => is_int($branchId) ? $branchId : null],
            'branches' => $this->branches(),
        ]);
    }

    /** Income and costs of each department, side by side (7.14). */
    public function departments(Request $request, Departments $departments): Response
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = max($from, $request->date('to')?->toDateString() ?? now()->toDateString());

        return Inertia::render('Finance/Reports/Departments', $departments->report($from, $to, app(BranchContext::class)->seen($request)) + ['filters' => ['from' => $from, 'to' => $to]]);
    }

    private function branches()
    {
        return app(BranchContext::class)->choices();
    }
}
