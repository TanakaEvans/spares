<?php

namespace App\Platform\Console;

use App\Platform\Models\Business;
use App\Platform\Models\DatabaseServer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PlatformServers extends Command
{
    protected $signature = 'platform:servers {--add= : a name from DATABASE_SERVERS in .env} {--most=1 : how many businesses it may hold} {--open : new businesses may be made on it}';

    protected $description = 'The database servers, and adding one';

    public function handle(): int
    {
        if ($name = $this->option('add')) {
            if (! config("database.connections.{$name}.is_server")) {
                $this->error("Put {$name} into DATABASE_SERVERS in .env first, with DB_".strtoupper($name).'_HOST and the rest.');

                return self::FAILURE;
            }
            DB::connection($name)->getPdo();
            DatabaseServer::updateOrCreate(['name' => $name], ['connection' => $name, 'max_businesses' => max(1, (int) $this->option('most')), 'accepts_new' => (bool) $this->option('open')]);
        }
        $this->table(['Name', 'Address', 'Businesses', 'At most', 'New ones', 'Reading copy', 'Answers'], DatabaseServer::orderBy('id')->get()->map(function (DatabaseServer $s) {
            $c = config("database.connections.{$s->connection}") ?? [];
            try {
                DB::connection($s->connection)->select('select 1');
                $answers = 'yes';
            } catch (\Throwable) {
                $answers = 'NO';
            }

            return [$s->name, ($c['host'] ?? '').':'.($c['port'] ?? ''), Business::where('database_server_id', $s->id)->count(), $s->max_businesses, $s->accepts_new ? 'yes' : 'no', $c['read_host'] ?? '-', $answers];
        }));

        return self::SUCCESS;
    }
}
