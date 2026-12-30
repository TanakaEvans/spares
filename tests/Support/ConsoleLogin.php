<?php

namespace Tests\Support;

use App\Platform\Models\Business;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformUser;
use App\Platform\Models\Subscription;
use App\Platform\Seeders\PlanSeeder;
use App\Platform\Services\SubscriptionService;
use App\Platform\Tenancy\ContextBootstrapper;

/** Our own side: plans in the register, somebody signed in at the console. */
trait ConsoleLogin
{
    protected function console(string $path = ''): string
    {
        return 'http://console.sparespro.test/'.ltrim($path, '/');
    }

    protected function site(string $path = ''): string
    {
        return 'http://sparespro.test/'.ltrim($path, '/');
    }

    protected function staff(string $role = 'owner', ?int $partner = null): PlatformUser
    {
        return PlatformUser::create(['name' => ucfirst($role), 'email' => $role.uniqid().'@ours.test', 'role' => $role, 'partner_id' => $partner,
            'password' => 'Long-password-1', 'active' => true, 'two_factor_confirmed_at' => now()]);
    }

    protected function asStaff(PlatformUser $user): static
    {
        // Moving to another address forgets who was here, as IdentifyBusiness does.
        tenancy()->end();
        ContextBootstrapper::forgetPeople();
        $this->actingAs($user, 'platform');
        $this->app['auth']->shouldUse('web'); // the console names its own guard

        return $this->withSession(['console.two_step' => $user->id]);
    }

    protected function plan(string $key): Plan
    {
        if (Plan::count() === 0) {
            (new PlanSeeder)->run();
        }

        return Plan::where('key', $key)->firstOrFail();
    }

    protected function subscribe(Business $shop, string $plan = 'business', string $period = 'month'): Subscription
    {
        return app(SubscriptionService::class)->start($shop, $this->plan($plan)->current(), $period);
    }
}
