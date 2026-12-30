<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\FranchiseFees;
use App\Support\CsvExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class FranchiseFeeController extends Controller
{
    public function index(Request $request, FranchiseFees $fees, BranchContext $context): Response
    {
        [$from, $to] = $this->days($request);

        return Inertia::render('Reports/FranchiseFees', ['rows' => $fees->for($from, $to, $context->reachable()), 'from' => $from, 'to' => $to]);
    }

    public function export(Request $request, FranchiseFees $fees, BranchContext $context): HttpResponse
    {
        [$from, $to] = $this->days($request);

        return CsvExport::download("franchise-fees-{$from}-{$to}.csv", ['Branch', 'Sales without VAT', 'Fee %', 'Fee'], array_map(fn ($r) => [$r['name'], number_format($r['sales'], 2, '.', ''), $r['percent'], number_format($r['fee'], 2, '.', '')], $fees->for($from, $to, $context->reachable())));
    }

    /** @return array{string, string} the month before this one, unless asked */
    private function days(Request $request): array
    {
        $from = $request->date('from')?->toDateString() ?? today()->startOfMonth()->subMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? today()->startOfMonth()->subDay()->toDateString();

        return [$from, max($from, $to)];
    }
}
