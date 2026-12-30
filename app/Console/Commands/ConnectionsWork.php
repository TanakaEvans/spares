<?php

namespace App\Console\Commands;

use App\Connections\FileJobs;
use App\Connections\Messages;
use App\Platform\Models\Business;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ConnectionsWork extends Command
{
    protected $signature = 'connections:work';

    protected $description = 'Send waiting messages to other programs, and send or fetch the files that are due';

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
                Log::error('connections.work_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function work(): void
    {
        app(Messages::class)->send();
        app(FileJobs::class)->work();
        DB::table('api_answers')->where('created_at', '<', now()->subDays((int) config('connections.keep_days')))->delete();
    }
}
