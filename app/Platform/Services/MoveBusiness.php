<?php

namespace App\Platform\Services;

use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Business;
use App\Platform\Models\DatabaseServer;
use App\Services\BackupService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Moves the database of one business to another server. It is shut from the
 * copying to the comparison; until every table is equal the old one stays the
 * real one, and afterwards it is kept until somebody removes it.
 */
class MoveBusiness
{
    public const KEEP_DAYS = 7;

    public function __construct(private readonly BackupVault $vault, private readonly BackupService $backups, private readonly SqlLoader $loader, private readonly BooksComparison $books) {}

    /** @return array{shut:int,tables:int} seconds nobody could work, and tables compared */
    public function move(Business $business, DatabaseServer $to): array
    {
        $this->refuse($business, $to);
        $this->vault->backup($business); // an ordinary one first, while everybody works on
        $target = $this->at($business, $to->connection);
        $source = $this->at($business, $business->server->connection);
        $dump = tempnam(sys_get_temp_dir(), 'sp');
        $made = $closed = false;

        $business->shut(120);
        $start = microtime(true);
        try {
            $this->endWork($source);
            $business->within(fn () => $this->backups->dumpTo($dump));
            $manager = $target->database()->manager();
            if ($manager->databaseExists($target->database()->getName())) {
                throw new RefusedException("There is already a database called {$target->database()->getName()} on {$to->name}. Look what it is before you remove it.");
            }
            $made = true;
            $manager->createDatabase($target);
            [$now, $figures] = $target->within(function () use ($dump) {
                $this->loader->load(DB::connection(), $dump);
                DB::purge('tenant');

                return [$this->vault->counts(), $this->books->figures()];
            });
            if ($different = array_keys(array_diff_assoc($business->within(fn () => $this->books->figures()), $figures))) {
                throw new RuntimeException('The books are different: '.implode(', ', array_slice($different, 0, 10)));
            }
            // From here nobody can write to the old one any more; only then is the last comparison worth something.
            $closed = $this->close($source);
            $then = $this->vault->counts($this->asAdmin($source));
            if ($this->version($source) !== $this->version($target)) { // another version adds up its checksums differently
                [$then, $now] = array_map(fn ($c) => array_map(fn ($v) => Str::before($v, '/'), $c), [$then, $now]);
            }
            if ($different = array_keys(array_diff_assoc($then, $now) + array_diff_assoc($now, $then))) {
                throw new RuntimeException('Different after copying: '.implode(', ', array_slice($different, 0, 10)));
            }
            $business->setInternal('db_connection', $to->connection);
            $business->fill(['database_server_id' => $to->id, 'moved_from' => ['server' => $source->server->name, 'connection' => $source->server->connection, 'at' => now()->toIso8601String()]])->save();
        } catch (Throwable $e) {
            tenancy()->end();
            if ($closed) {
                $source->database()->manager()->createUser($source->database());
            }
            if ($made) {
                $this->remove($target);
            }
            Log::critical('platform.move_failed', ['business' => $business->id, 'to' => $to->name, 'error' => $e->getMessage()]);
            throw $e;
        } finally {
            DB::purge('move_admin');
            @unlink($dump);
            Business::whereKey($business->id)->firstOrFail()->openAgain();
        }
        $business->refresh();
        $shut = (int) ceil(microtime(true) - $start);
        Log::info('platform.business_moved', ['business' => $business->id, 'to' => $to->name, 'shut_seconds' => $shut]);

        return ['shut' => $shut, 'tables' => count($now)];
    }

    /** Remove the old database. Not in the first days: somebody may find something. */
    public function finish(Business $business): void
    {
        $from = $business->moved_from ?? throw new RefusedException('This business was not moved, or the old database is gone already.');
        $until = CarbonImmutable::parse($from['at'])->addDays(self::KEEP_DAYS);
        if ($until->isFuture()) {
            throw new RefusedException('The old database is kept until '.$until->toDateString().'.');
        }
        if ($from['connection'] === $business->server->connection) {
            throw new RefusedException('That is the database in use now.');
        }
        $this->remove($this->at($business, $from['connection']));
        $business->update(['moved_from' => null]);
    }

    private function refuse(Business $business, DatabaseServer $to): void
    {
        if (in_array($business->status, ['creating', 'closed', 'deleted'], true)) {
            throw new RefusedException('This business is not open.');
        }
        if ($business->release !== config('tenancy.release')) {
            throw new RefusedException('Bring it to this release first: businesses:update --business='.$business->slug.'.');
        }
        if ($business->database_server_id === $to->id) {
            throw new RefusedException("It is on {$to->name} already.");
        }
        if ($business->moved_from) {
            throw new RefusedException('The old database of the last move is still there. Remove it first (--finish).');
        }
        if (Business::where('database_server_id', $to->id)->count() >= $to->max_businesses) {
            throw new RefusedException("{$to->name} is full.");
        }
        DB::connection($to->connection)->getPdo(); // answers?
    }

    /** The same business, as it is or would be on that server. Never saved. */
    private function at(Business $business, string $connection): Business
    {
        $there = clone $business;
        $there->setInternal('db_connection', $connection);
        $there->unsetRelation('server');
        $there->setRelation('server', DatabaseServer::where('connection', $connection)->first());

        return $there;
    }

    private function remove(Business $there): void
    {
        $config = $there->database();
        if (! str_starts_with((string) $config->getName(), (string) config('tenancy.database.prefix'))) {
            throw new RuntimeException('Refusing to delete a database that the platform did not create.');
        }
        DB::purge('tenant');
        if ($config->manager()->databaseExists($config->getName())) {
            $config->manager()->deleteDatabase($there);
        }
        if (method_exists($config->manager(), 'deleteUser')) {
            $config->manager()->deleteUser($config);
        }
    }

    /** Its login is gone and whoever was still busy is cut off. */
    private function close(Business $source): bool
    {
        $manager = $source->database()->manager();
        if (! method_exists($manager, 'deleteUser')) {
            return false;
        }
        DB::purge('tenant');
        $manager->deleteUser($source->database());
        $this->endWork($source);

        return true;
    }

    private function endWork(Business $source): void
    {
        $admin = DB::connection($source->server->connection);
        if ($admin->getDriverName() !== 'mysql') {
            return;
        }
        foreach ($admin->select('select ID from information_schema.processlist where USER = ?', [$source->database()->getUsername()]) as $row) {
            try {
                $admin->statement('KILL '.(int) $row->ID);
            } catch (Throwable) { // it had just finished by itself
            }
        }
    }

    private function asAdmin(Business $there): Connection
    {
        $config = $there->database();
        config(['database.connections.move_admin' => $config->manager()->makeConnectionConfig(config("database.connections.{$there->server->connection}"), $config->getName())]);
        DB::purge('move_admin');

        return DB::connection('move_admin');
    }

    private function version(Business $there): string
    {
        $db = DB::connection($there->server->connection);

        return $db->getDriverName() === 'mysql' ? $db->selectOne('select version() as v')->v : '';
    }
}
