<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesReportController extends Controller
{
    public function index(Request $request, ReportService $reports): Response
    {
        [$from, $to, $branchId] = $this->range($request);

        return Inertia::render('Reports/Sales/Index', [
            'summary' => $reports->salesSummary($from, $to, $branchId),
            'byCategory' => $reports->salesByCategory($from, $to, $branchId),
            'byCustomer' => $reports->salesByCustomer($from, $to, 15, $branchId),
            'topParts' => $reports->topPartsByValue($from, $to, 15, $branchId),
            'kits' => app(FeatureService::class)->enabled('sales.kits') ? $reports->kits($from, $to, $branchId) : null,
            'branches' => app(BranchContext::class)->choices(),
            'filters' => ['from' => $from, 'to' => $to, 'branch_id' => is_int($branchId) ? $branchId : null],
        ]);
    }

    private function range(Request $request): array
    {
        return [
            $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString(),
            $request->date('to')?->toDateString() ?? now()->toDateString(),
            app(BranchContext::class)->seen($request),
        ];
    }
}
