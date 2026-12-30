<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\MoneyDayWork;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class MoneyWork extends Command
{
    protected $signature = 'money:work {--summary : only send the day in short, to shops whose time has come}';

    protected $description = 'Promises to pay, bills that are due and other money warnings, for every shop on this server';

    public function handle(): int
    {
        $do = fn () => $this->option('summary') ? app(MoneyDayWork::class)->summary() : app(MoneyDayWork::class)->morning();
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
                Log::error('money.work_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
