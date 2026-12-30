<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Platform\Models\DatabaseServer;
use App\Services\ReadCopy;
use Illuminate\Console\Command;

class ReadCopyBeat extends Command
{
    protected $signature = 'read-copy:beat';

    protected $description = 'Write the time into each database that has a reading copy';

    public function handle(ReadCopy $copy): int
    {
        if (! config('tenancy.enabled')) {
            $copy->place() && $copy->beat();

            return self::SUCCESS;
        }
        $servers = DatabaseServer::all()->filter(fn ($s) => filled(config("database.connections.{$s->connection}.read_host")))->pluck('id');
        foreach (Business::whereIn('database_server_id', $servers)->where('status', 'active')->whereNull('shut_until')->cursor() as $business) {
            try {
                $business->within(fn () => $copy->beat());
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
