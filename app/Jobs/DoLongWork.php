<?php

namespace App\Jobs;

use App\Models\LongWork;
use App\Services\Background;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

class DoLongWork implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** A queue may offer it again while the first is still busy: the second finds it taken and leaves. */
    public int $tries = 3;

    public int $timeout = 7200;

    public function __construct(public readonly int $workId) {}

    public function handle(Background $background): void
    {
        if ($work = LongWork::find($this->workId)) {
            $background->run($work);
        }
    }
}
