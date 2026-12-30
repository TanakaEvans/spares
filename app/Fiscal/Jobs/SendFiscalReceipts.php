<?php

namespace App\Fiscal\Jobs;

use App\Fiscal\FiscalService;
use App\Fiscal\Models\FiscalDevice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** Right after a sale. If it fails or is lost, `fiscal:work` sends the same a minute later. */
class SendFiscalReceipts implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 330;

    public function __construct(public readonly int $deviceId) {}

    public function handle(FiscalService $fiscal): void
    {
        if ($device = FiscalDevice::find($this->deviceId)) {
            $fiscal->work($device);
        }
    }
}
