<?php

namespace App\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Listeners\BootstrapTenancy;
use Stancl\Tenancy\Listeners\RevertToCentralContext;

/** Wires many-businesses mode. Does nothing to a one-business installation (TENANCY_ENABLED=false). */
class PlatformServiceProvider extends ServiceProvider
{
    /** Commands that must never run without naming a business. */
    private const NEEDS_A_BUSINESS = ['migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:seed', 'db:wipe',
        'backup:run', 'health:run', 'spares:import-invoices', 'spares:import-parts-list', 'catalogue:import'];

    public function register(): void
    {
        config(['tenancy.central_storage' => $this->app->storagePath()]);
        if (config('tenancy.enabled')) {
            // Without a business there is only the central database: nothing of any shop is reachable by accident.
            config([
                'database.default' => 'central',
                'queue.connections.database.connection' => 'central',
                'queue.failed.database' => 'central',
                'queue.batching.database' => 'central',
            ]);
        }
    }

    public function boot(): void
    {
        Event::listen(TenancyInitialized::class, BootstrapTenancy::class);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);

        if ($this->app->runningInConsole()) {
            $this->commands(array_map(
                fn (string $f) => 'App\\Platform\\Console\\'.basename($f, '.php'),
                glob(app_path('Platform/Console/*.php')) ?: []
            ));
            $asked = $_SERVER['argv'][1] ?? '';
            if (config('tenancy.enabled') && ! $this->app->runningUnitTests() && in_array($asked, self::NEEDS_A_BUSINESS, true)) {
                throw new RuntimeException("`{$asked}` needs a business. Use `platform:install` for the central database, or `businesses:run \"{$asked}\" --business=...`.");
            }
        }
    }
}
