<?php

namespace App\Services;

use App\Platform\Models\DatabaseServer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use Throwable;

/**
 * A copy of the database for heavy reports. Only reading goes there; whatever
 * is written, and everything read after that in the same request, stays with
 * the main database. A copy that is behind or does not answer is left alone.
 */
class ReadCopy
{
    /** @return array{host:string,port:string|int}|null */
    public function place(): ?array
    {
        $server = tenant() ? config('database.connections.'.(DatabaseServer::find(tenant()->database_server_id)?->connection ?? 'central')) : null;
        $host = tenant() ? ($server['read_host'] ?? null) : config('ops.read_host');
        $port = tenant() ? ($server['read_port'] ?? null) : config('ops.read_port');

        return $host ? ['host' => $host, 'port' => $port ?: 3306] : null;
    }

    public function beat(): void
    {
        DB::table('read_copy_beats')->updateOrInsert(['id' => 1], ['at' => now()]);
    }

    /** @return bool whether reading now goes to the copy */
    public function use(): bool
    {
        if (DB::getDriverName() !== 'mysql' || ! $place = $this->place()) {
            return false;
        }
        try {
            $pdo = $this->open($place + DB::connection()->getConfig());
            $at = $pdo->query('select `at` from read_copy_beats where id = 1')->fetchColumn();
            $behind = $at ? (int) Carbon::parse($at)->diffInSeconds(now()) : null;
            if ($behind === null || $behind > config('ops.read_max_behind')) {
                Log::warning('read_copy.behind', ['seconds' => $behind]);

                return false;
            }
            DB::connection()->setReadPdo($pdo);

            return true;
        } catch (Throwable $e) {
            Log::warning('read_copy.no_answer', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public function stop(): void
    {
        DB::connection()->setReadPdo(null);
    }

    /** Seconds behind; null when it does not answer or never got a beat. */
    public function behind(): ?int
    {
        try {
            $at = $this->open($this->place() + DB::connection()->getConfig())->query('select `at` from read_copy_beats where id = 1')->fetchColumn();

            return $at ? (int) Carbon::parse($at)->diffInSeconds(now()) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function open(array $config): PDO
    {
        unset($config['read'], $config['write'], $config['url'], $config['unix_socket']);
        $config['options'] = [PDO::ATTR_TIMEOUT => 3] + ($config['options'] ?? []);

        return app('db.factory')->make($config, 'read_copy')->getPdo();
    }
}
