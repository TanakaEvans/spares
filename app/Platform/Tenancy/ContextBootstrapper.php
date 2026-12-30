<?php

namespace App\Platform\Tenancy;

use Illuminate\Support\Facades\Context;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/** Forgets who was signed in at the previous business and marks every log line with the business. */
class ContextBootstrapper implements TenancyBootstrapper
{
    private ?string $mailer = null;

    public function bootstrap(Tenant $tenant): void
    {
        $this->mailer ??= config('mail.default');
        // A practice shop writes to nobody, whatever is typed in.
        config(['mail.default' => $tenant->practice_of ? 'array' : $this->mailer]);
        $this->forgetUnlessSignedIn();
        Context::add('business', $tenant->getTenantKey());
    }

    public function revert(): void
    {
        config(['mail.default' => $this->mailer ?? config('mail.default')]);
        $this->forgetUnlessSignedIn();
        Context::forget('business');
    }

    /** Our console may look into a business in the middle of a page; it must stay signed in. */
    private function forgetUnlessSignedIn(): void
    {
        if (! app()->resolved('session.store') || ! app('session.store')->isStarted()) {
            self::forgetPeople();
        }
        app('mail.manager')->forgetMailers();
    }

    public static function forgetPeople(): void
    {
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app()->forgetInstance('redirect'); // it holds the old session, so messages would go to nobody
    }
}
