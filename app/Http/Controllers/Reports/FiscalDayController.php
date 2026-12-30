<?php

namespace App\Http\Controllers\Reports;

use App\Fiscal\FiscalPaper;
use App\Fiscal\FiscalService;
use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\BranchContext;
use App\Services\DocumentPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The fiscal day at cash-up: close it, and print its report. */
class FiscalDayController extends Controller
{
    public function __construct(private readonly BranchContext $branches) {}

    public function close(Request $request, FiscalService $fiscal, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer']]);
        $this->mine((int) $data['branch_id']);
        $device = FiscalDevice::where('branch_id', $data['branch_id'])->firstOrFail();
        $day = $fiscal->closeDay($device);
        if (! $day) {
            return back()->with('error', 'No fiscal day is open. The next sale opens one.');
        }
        $audit->record('fiscal.day_closed', $device->branch, null, ['day' => $day->day_no], userId: $request->user()->id, branchId: $device->branch_id);

        return back()->with('success', "Fiscal day {$day->day_no} is closed. The next sale opens a new one.");
    }

    public function print(FiscalDay $day, FiscalPaper $paper, DocumentPdfService $pdf): Response
    {
        $this->mine($day->device->branch_id);

        return $pdf->slip('print.fiscal-day', ['f' => $paper->day($day)], $day->device->branch_id)->stream("fiscal-day-{$day->day_no}.pdf");
    }

    private function mine(int $branch): void
    {
        $mine = $this->branches->reachable();
        abort_unless($mine === null || in_array($branch, $mine, true), 403);
    }
}
