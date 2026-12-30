<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\ApprovalService;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RemindApprovals extends Command
{
    protected $signature = 'approvals:remind';

    protected $description = 'Ask again where nobody answered a question for approval, for every shop on this server';

    public function handle(): int
    {
        if (! config('tenancy.enabled')) {
            $this->work();

            return self::SUCCESS;
        }
        $failed = 0;
        foreach (Business::whereNotIn('status', ['creating', 'closed', 'deleted'])->cursor() as $business) {
            try {
                $business->within(fn () => $this->work());
            } catch (Throwable $e) { // one shop's fault does not stop the others
                $failed++;
                Log::error('approvals.remind_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function work(): void
    {
        app(ApprovalService::class)->remind((int) app(SettingsService::class)->get('approvals.remind_after_hours'));
    }
}
