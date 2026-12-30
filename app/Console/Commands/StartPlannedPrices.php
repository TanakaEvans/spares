<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\PlannedPrices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class StartPlannedPrices extends Command
{
    protected $signature = 'prices:start';

    protected $description = 'Put the prices in place that start today, for every shop on this server';

    public function handle(): int
    {
        if (! config('tenancy.enabled')) {
            app(PlannedPrices::class)->apply();

            return self::SUCCESS;
        }
        $failed = 0;
        foreach (Business::whereNotIn('status', ['creating', 'closed', 'deleted'])->cursor() as $business) {
            try {
                $business->within(fn () => app(PlannedPrices::class)->apply());
            } catch (Throwable $e) { // one shop's fault does not stop the others
                $failed++;
                Log::error('prices.start_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
