<?php

namespace App\Providers;

use App\Connections\Messages;
use App\Models\Company;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\CountryService;
use App\Services\FeatureService;
use App\Services\Safety\SignIns;
use App\Services\SettingsService;
use App\Support\DayFilters;
use App\Support\LongList;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One copy per request or job: a saved setting is seen everywhere at once.
        $this->app->scoped(SettingsService::class);
        $this->app->scoped(CountryService::class);
        $this->app->scoped(FeatureService::class);
        $this->app->scoped(BranchContext::class);

        // It shows queries and settings: never where strangers' shops live, whatever .env says.
        if (config('tenancy.enabled')) {
            config(['debugbar.enabled' => false]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($proxies = config('safety.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }
        DayFilters::register();
        LongList::register();
        Messages::listen();
        Company::saved(fn () => app(CountryService::class)->forget());
        Event::listen(function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                session(['signed_in_at' => now()->getTimestamp()]);
                if (request()->hasSession()) {
                    app(SignIns::class)->begin($event->user, request());
                }
            }
        });

        // Older MySQL / MariaDB (pre-5.7.7 / < 10.2, or innodb_large_prefix off)
        // cap a utf8mb4 index at 191 chars; without this, migrate:fresh fails on
        // string primary keys like password_reset_tokens.email ("1071 key too long").
        // Harmless on newer servers. Keep below any index that needs full length.
        Schema::defaultStringLength(191);
    }
}
