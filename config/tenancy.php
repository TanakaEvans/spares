<?php

use App\Platform\Models\Business;
use App\Platform\Models\BusinessDomain;
use App\Platform\Tenancy\CacheBootstrapper;
use App\Platform\Tenancy\ContextBootstrapper;
use App\Platform\Tenancy\MySqlManager;
use App\Platform\Tenancy\SqliteManager;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;

/*
|--------------------------------------------------------------------------
| Many businesses on one application (docs/product/10-saas-architecture.md)
|--------------------------------------------------------------------------
| Off: one business per installation, exactly as before. On: every request is
| matched to a business by its web address and switched to that business's own
| database, cache, files and jobs before anything else runs.
*/

return [
    'enabled' => (bool) env('TENANCY_ENABLED', false),

    // https://{shop}.{base_domain} is a shop, https://console.{base_domain} is ours.
    'base_domain' => env('TENANCY_BASE_DOMAIN', 'sparespro.localhost'),
    'console_subdomain' => 'console',
    'reserved_addresses' => ['www', 'console', 'admin', 'api', 'app', 'mail', 'smtp', 'ftp', 'help', 'support', 'status', 'billing', 'static', 'assets', 'cdn', 'test', 'demo', 'root', 'sparespro'],

    'release' => env('APP_RELEASE', '12.0'),
    'alert_email' => env('PLATFORM_ALERT_EMAIL'),

    // Screens about the server itself. Not for shops on a shared server.
    // Screens that only make sense when SparesPro is hosted by us.
    'hosted_screens' => ['my-business.plan', 'my-business.plan.*', 'my-business.support', 'my-business.support.*', 'help.ask', 'help.send', 'help.practice', 'support.*'],
    'server_screens' => ['my-business.licence', 'my-business.licence.store', 'admin.backups.index', 'admin.backups.store', 'admin.backups.download', 'system.logs', 'admin.comms.index', 'admin.comms.update'],

    'backup' => [
        // Second location (another disk or mounted off-site folder); copies there are encrypted.
        'second_location' => env('PLATFORM_BACKUP_DIR'),
        'key' => env('PLATFORM_BACKUP_KEY'),
    ],

    // ── Package settings ────────────────────────────────────────────────
    'tenant_model' => Business::class,
    'domain_model' => BusinessDomain::class,
    'id_generator' => null,
    'central_domains' => [],
    'routes' => false,
    'features' => [],
    // Order matters: cache and context need the business's database to be in place.
    'bootstrappers' => [
        DatabaseTenancyBootstrapper::class,
        CacheBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
        QueueTenancyBootstrapper::class,
        ContextBootstrapper::class,
    ],
    'database' => [
        'central_connection' => 'central',
        'template_tenant_connection' => null,
        'prefix' => env('TENANCY_DB_PREFIX', 'sp_'),
        'suffix' => '',
        'managers' => ['mysql' => MySqlManager::class, 'mariadb' => MySqlManager::class, 'sqlite' => SqliteManager::class],
        'sqlite_directory' => null, // tests only
    ],
    'filesystem' => [
        'suffix_base' => 'businesses/',
        'disks' => ['local', 'public'],
        'root_override' => ['local' => '%storage_path%/app/private/', 'public' => '%storage_path%/app/public/'],
        'suffix_storage_path' => true,
        'asset_helper_tenancy' => false,
    ],
    'migration_parameters' => ['--force' => true, '--path' => [database_path('migrations')], '--realpath' => true],
    'seeder_parameters' => ['--class' => 'DatabaseSeeder'],
];
