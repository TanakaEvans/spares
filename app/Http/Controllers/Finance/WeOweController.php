<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\WeOweService;
use App\Support\ListExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class WeOweController extends Controller
{
    public function index(WeOweService $owe, BranchContext $branches): Response
    {
        $rows = $owe->rows($branches->seen());

        return Inertia::render('Finance/WeOwe', ['suppliers' => $rows, 'calendar' => $owe->calendar($rows->pluck('items')->flatten(1)),
            'totals' => ['total' => round($rows->sum('total'), 2), 'soon' => round($rows->sum('soon'), 2), 'late' => round($rows->sum('late'), 2)]]);
    }

    public function export(Request $request, WeOweService $owe, BranchContext $branches): HttpResponse
    {
        return ListExport::respond($request, 'whom-we-owe', 'Whom we owe', ['Supplier', 'Late', 'Due in 7 days', 'Total', 'Oldest due'],
            $owe->rows($branches->seen())->map(fn ($r) => [$r['name'], number_format($r['late'], 2, '.', ''), number_format($r['soon'], 2, '.', ''), number_format($r['total'], 2, '.', ''), $r['oldest_due']]));
    }
}
