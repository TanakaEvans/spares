<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\DatabaseServer;
use App\Platform\Services\MoveBusiness;
use App\Platform\Services\PlatformAudit;
use Illuminate\Console\Command;

class BusinessesMove extends Command
{
    protected $signature = 'businesses:move {business} {server? : name from platform:servers} {--finish : remove the old database, a week later} {--yes}';

    protected $description = 'Move one business to another database server. It is shut for the minutes that takes';

    use PicksBusinesses;

    public function handle(MoveBusiness $mover, PlatformAudit $audit): int
    {
        $business = $this->one($this->argument('business'));
        try {
            if ($this->option('finish')) {
                $from = $business->moved_from['server'] ?? '';
                if (! $this->option('yes') && ! $this->confirm("Remove the old database of {$business->name} on {$from} for good?")) {
                    return self::FAILURE;
                }
                $mover->finish($business);
                $audit->record('business.move_finished', $business->id, 'On the server', ['server' => $from]);
                $this->info('The old database is gone.');

                return self::SUCCESS;
            }
            $to = DatabaseServer::where('name', $this->argument('server'))->first() ?? throw new RefusedException('Give the name of a server from platform:servers.');
            if (! $this->option('yes') && ! $this->confirm("{$business->name} is shut while it moves to {$to->name}. Tell them first. Start now?")) {
                return self::FAILURE;
            }
            $was = $business->server->name;
            $done = $mover->move($business, $to);
            $audit->record('business.moved', $business->id, 'On the server', ['server' => $was], ['server' => $to->name] + $done);
            $this->info("Moved. {$done['tables']} tables are equal. Shut for {$done['shut']} seconds. The old database stays for ".MoveBusiness::KEEP_DAYS.' days; then: businesses:move '.$business->slug.' --finish');
        } catch (\Throwable $e) {
            $this->error(($e instanceof RefusedException ? $e->userMessage() : $e->getMessage()).($this->option('finish') ? ' Nothing was removed.' : ' Nothing was moved; the business works where it was.'));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
