<?php

namespace App\Console\Commands;

use App\Fiscal\FiscalService;
use App\Fiscal\FiscalState;
use App\Fiscal\Models\FiscalDevice;
use App\Platform\Models\Business;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class FiscalWork extends Command
{
    protected $signature = 'fiscal:work';

    protected $description = 'Send fiscal receipts that are still waiting, and close fiscal days that have been open too long';

    public function handle(): int
    {
        if (! config('tenancy.enabled')) {
            return $this->shop() ? self::SUCCESS : self::FAILURE;
        }
        $good = true;
        // Only shops that are connected (FiscalConnect), so we do not open every database each minute.
        foreach (Business::whereNotIn('status', ['creating', 'closed', 'deleted'])->whereNull('practice_of')->where('data->fiscal', true)->cursor() as $business) {
            try {
                $told = $business->fiscal_state ?? [];
                $now = $business->within(function () use (&$good) {
                    $good = $this->shop() && $good;

                    return $this->tell();
                });
                // For the console: at once when something changed, otherwise once an hour as a sign of life.
                if (($told['branches'] ?? null) != $now || Carbon::parse($told['at'] ?? '2000-01-01')->lt(now()->subHour())) {
                    $business->update(['fiscal_state' => ['at' => now()->toDateTimeString(), 'branches' => $now]]);
                }
            } catch (Throwable $e) {
                $good = false;
                Log::error('fiscal.work_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $good ? self::SUCCESS : self::FAILURE;
    }

    /** How each branch is, without a figure of the shop. @return list<array> */
    private function tell(): array
    {
        $state = app(FiscalState::class);

        return FiscalDevice::with('branch')->whereNotNull('certificate')->get()->map(function (FiscalDevice $d) use ($state) {
            $is = $state->of($d);

            return ['branch' => $d->branch->name, 'device' => $d->device_no, 'live' => $d->live, 'starts_on' => $d->starts_on?->toDateString(), 'status' => $is['status'], 'words' => $is['status'] === 'ok' ? null : $is['words']];
        })->all();
    }

    private function shop(): bool
    {
        $good = true;
        foreach (FiscalDevice::whereNotNull('certificate')->get() as $device) {
            try {
                app(FiscalService::class)->closeIfDue($device);
                app(FiscalService::class)->work($device);
            } catch (Throwable $e) { // one branch's fault does not stop the others
                $good = false;
                Log::error('fiscal.work_failed', ['device' => $device->device_no, 'error' => $e->getMessage()]);
            }
        }

        return $good;
    }
}
