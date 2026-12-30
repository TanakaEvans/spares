<?php

namespace App\Platform\Tenancy;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Gives every business its own cache. The package's version needs cache tags,
 * which the database cache does not have; and an open cache store keeps talking
 * to the previous business's database, so the stores are reopened on a switch.
 */
class CacheBootstrapper implements TenancyBootstrapper
{
    private ?string $centralPrefix = null;

    public function bootstrap(Tenant $tenant): void
    {
        $this->centralPrefix ??= (string) config('cache.prefix');
        $this->reopen('b_'.$tenant->getTenantKey().'_');
    }

    public function revert(): void
    {
        $this->reopen($this->centralPrefix ?? (string) config('cache.prefix'));
    }

    private function reopen(string $prefix): void
    {
        config(['cache.prefix' => $prefix]);
        Cache::forgetDriver(array_keys((array) config('cache.stores')));
        app()->forgetInstance('cache.store');
        app()->forgetInstance(RateLimiter::class);
        Cache::clearResolvedInstance('cache.store');
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstances();
    }
}
