<?php

namespace App\Platform\Console;

use App\Platform\Models\DatabaseServer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PlatformInstall extends Command
{
    protected $signature = 'platform:install';

    protected $description = 'Create or update the central database (the register of businesses). Safe to run again';

    public function handle(): int
    {
        $cfg = config('database.connections.central');
        if ($cfg['driver'] === 'mysql') {
            if (! preg_match('/^[A-Za-z0-9_]+$/', $cfg['database']) || $cfg['database'] === config('database.connections.mysql.database')) {
                $this->error('CENTRAL_DB_DATABASE must be its own database, not the one a shop already uses.');

                return self::FAILURE;
            }
            config(['database.connections.central_setup' => ['database' => null] + $cfg]);
            DB::connection('central_setup')->statement("CREATE DATABASE IF NOT EXISTS `{$cfg['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            DB::purge('central_setup');
        }
        $this->call('migrate', ['--database' => 'central', '--force' => true, '--realpath' => true, '--path' => self::paths()]);
        DatabaseServer::firstOrCreate(['name' => 'main'], ['connection' => 'central']);
        $this->call('db:seed', ['--class' => \App\Platform\Seeders\PlanSeeder::class, '--force' => true]);
        $this->info('Central database ready.');

        return self::SUCCESS;
    }

    /** The register's own tables, plus jobs and cache for our own pages. @return list<string> */
    public static function paths(): array
    {
        return [
            database_path('migrations/central'),
            ...glob(database_path('migrations/*_create_jobs_table.php')),
            ...glob(database_path('migrations/*_create_cache_table.php')),
        ];
    }
}
