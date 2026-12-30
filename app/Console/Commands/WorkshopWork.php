<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\ClockingService;
use App\Services\FollowUpService;
use App\Services\LateJobs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkshopWork extends Command
{
    protected $signature = 'workshop:work {--night : Work out when each car is due for its next service}';

    protected $description = 'Warn about cars that will not be ready in time and stop forgotten clocks, for every workshop on this server';

    public function handle(): int
    {
        $do = $this->option('night') ? fn () => app(FollowUpService::class)->workOutDates() : function () {
            app(ClockingService::class)->closeForgotten();
            app(LateJobs::class)->warn();
        };
        if (! config('tenancy.enabled')) {
            $do();

            return self::SUCCESS;
        }
        $failed = 0;
        foreach (Business::whereNotIn('status', ['creating', 'closed', 'deleted'])->cursor() as $business) {
            try {
                $business->within($do);
            } catch (Throwable $e) { // one shop's fault does not stop the others
                $failed++;
                Log::error('workshop.work_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
