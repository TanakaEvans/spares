<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\Safety\AuditChain;
use App\Services\Safety\ClearOld;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SafetyWork extends Command
{
    protected $signature = 'safety:work {--night : also go along the whole chain, and clear what is too old}';

    protected $description = 'Put new lines of "Who changed what" on the chain; at night check it and clear what the owner no longer keeps';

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
                Log::error('safety.work_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function work(): void
    {
        app(AuditChain::class)->seal();
        if ($this->option('night')) {
            app(ClearOld::class)->work();
            app(AuditChain::class)->seal();
            Cache::forever(AuditChain::CHECKED, app(AuditChain::class)->check());
        }
    }
}
