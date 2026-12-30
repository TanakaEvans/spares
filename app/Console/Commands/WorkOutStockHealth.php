<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\FeatureService;
use App\Services\StockHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkOutStockHealth extends Command
{
    protected $signature = 'stock:health';

    protected $description = 'Work out which stock earns and which stands still, for every shop on this server that uses it';

    public function handle(): int
    {
        $do = function () {
            if (app(FeatureService::class)->enabled('stock.health')) {
                app(StockHealthService::class)->workOut();
            }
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
                Log::error('stock.health_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
