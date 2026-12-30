<?php

namespace App\Platform\Tenancy;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;

/** File databases for the automated tests. */
class SqliteManager extends SQLiteDatabaseManager
{
    private string $connection = 'central';

    public function setConnection(string $connection): void
    {
        $this->connection = $connection;
    }

    private function file(string $name): string
    {
        return $name === ':memory:' ? $name : rtrim((string) (config("database.connections.{$this->connection}.directory") ?? config('tenancy.database.sqlite_directory')), '/\\').'/'.$name;
    }

    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        return file_put_contents($this->file($tenant->database()->getName()), '') !== false;
    }

    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        return @unlink($this->file($tenant->database()->getName()));
    }

    public function databaseExists(string $name): bool
    {
        return $name === ':memory:' || is_file($this->file($name));
    }

    public function makeConnectionConfig(array $baseConfig, string $databaseName): array
    {
        return ['database' => $this->file($databaseName)] + $baseConfig;
    }
}
