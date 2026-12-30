<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\GroupReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupReportController extends Controller
{
    public function __invoke(Request $request, GroupReportService $group, BranchContext $context): Response
    {
        abort_unless($context->mayAll(), 403, 'Only for people who may see every company.');
        $from = $request->date('from')?->toDateString() ?? today()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? today()->toDateString();

        return Inertia::render('Reports/Group', ['report' => $group->for($from, max($from, $to))]);
    }
}
