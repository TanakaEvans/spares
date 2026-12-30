<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\Background;
use App\Services\BookTotals;
use App\Services\OpenInvoices;
use App\Services\PartWords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class NightTotals extends Command
{
    protected $signature = 'speed:work';

    protected $description = 'Add up the books per day and make parts easy to find, for every shop on this server';

    public function handle(): int
    {
        $do = function () {
            $this->line(app(BookTotals::class)->build().' day(s) added up, '.PartWords::catchUp().' part(s) made findable.');
            if ($n = OpenInvoices::check()) {
                Log::warning('speed.marks_put_right', ['invoices' => $n]);
            }
            app(Background::class)->clear();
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
                Log::error('speed.work_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
