<?php

namespace App\Http\Controllers\Reports;

use App\Fiscal\FiscalState;
use App\Fiscal\Models\FiscalDevice;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\BranchContext;
use App\Services\CashPlaces;
use App\Services\CashupService;
use App\Services\CountryService;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Daily cash-up (Module 2.4 receipting). A read-only X/Z read of a branch's
 * takings by payment method and cashier, viewable on screen and printable.
 */
class CashupController extends Controller
{
    public function index(Request $request, CashupService $cashup): Response
    {
        [$date, $branchId] = $this->params($request);

        return Inertia::render('Reports/Cashup/Index', [
            'cashup' => $cashup->forDay($date, $branchId),
            'branches' => app(BranchContext::class)->choices(),
            'filters' => ['date' => $date, 'branch_id' => is_int($branchId) ? $branchId : null],
            'inTill' => app(CashPlaces::class)->inTill($branchId),
            'fiscal' => $this->fiscalDay($branchId),
            'foreignTills' => array_values(array_filter(app(CashPlaces::class)->inForeign($branchId), fn ($p) => $p['till'])),
        ]);
    }

    public function print(Request $request, CashupService $cashup, DocumentPdfService $pdf): HttpResponse
    {
        [$date, $branchId] = $this->params($request);
        $branch = $branchId ? Branch::find($branchId) : null;

        return $pdf->render('print.cashup', [
            'cashup' => $cashup->forDay($date, $branchId),
            'branchName' => $branch?->name ?? 'All branches',
        ], $branchId)->stream("cashup-{$date}.pdf");
    }

    /** The fiscal day of the branch, when it gives fiscal receipts. */
    private function fiscalDay(int $branchId): ?array
    {
        $device = FiscalDevice::where('branch_id', $branchId)->first();
        if (! $device?->counts()) {
            return null;
        }
        $show = fn ($day) => $day ? ['id' => $day->id, 'no' => $day->day_no, 'opened' => $day->opened_at->toIso8601String(), 'closed' => $day->closed_at?->toIso8601String(), 'accepted' => $day->accepted_at !== null, 'receipts' => $day->receipts()->count()] : null;

        return ['office' => app(CountryService::class)->fact('tax_office', null, $device->country), 'state' => app(FiscalState::class)->of($device),
            'open' => $show($device->days()->whereNull('closed_at')->first()), 'last' => $show($device->days()->whereNotNull('closed_at')->latest('day_no')->first())];
    }

    /** @return array{0:string,1:?int} */
    private function params(Request $request): array
    {
        $date = $request->date('date')?->toDateString() ?? now()->toDateString();
        $branchId = $request->integer('branch_id') ?: app(BranchContext::class)->current()->id;

        return [$date, $branchId];
    }
}
