<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\ClockingService;
use App\Services\FeatureService;
use App\Services\FollowUpService;
use App\Services\ReportService;
use App\Services\TargetService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkshopReportController extends Controller
{
    public function index(Request $request, ReportService $reports): Response
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $branchId = app(BranchContext::class)->seen($request);

        return Inertia::render('Reports/Workshop/Index', [
            'productivity' => $reports->workshopProductivity($from, $to, $branchId),
            'profitability' => $reports->jobProfitability($from, $to, $branchId),
            'clock' => app(FeatureService::class)->enabled('workshop.clocking', $branchId) ? app(ClockingService::class)->figures($from, $to, $branchId) : null,
            'targets' => app(FeatureService::class)->enabled('workshop.incentives') && $request->user()->mayUse('see.cost') ? app(TargetService::class)->rows($from, $to, $branchId) : null,
            'brought' => app(FeatureService::class)->enabled('workshop.follow_ups', $branchId) ? app(FollowUpService::class)->brought($from, $to, $branchId) : null, 'countsFor' => FollowUpService::COUNTS_FOR_DAYS,
            'branches' => app(BranchContext::class)->choices(),
            'filters' => ['from' => $from, 'to' => $to, 'branch_id' => is_int($branchId) ? $branchId : null],
        ]);
    }
}
