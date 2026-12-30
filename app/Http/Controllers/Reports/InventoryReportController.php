<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryReportController extends Controller
{
    public function index(Request $request, ReportService $reports): Response
    {
        $branchId = app(BranchContext::class)->seen($request);
        $filter = $request->string('filter')->toString() ?: null;

        return Inertia::render('Reports/Inventory/Index', [
            'stockValue' => $reports->stockValue($branchId),
            'onHand' => $reports->stockOnHand($branchId, $filter),
            'ageing' => $reports->stockAgeing($branchId),
            'notMoving' => $reports->notMoving($branchId),
            'branches' => app(BranchContext::class)->choices(),
            'filters' => ['branch_id' => is_int($branchId) ? $branchId : null, 'filter' => $filter],
        ]);
    }
}
