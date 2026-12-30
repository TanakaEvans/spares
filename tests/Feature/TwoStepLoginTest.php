<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Platform\Services\TwoStep;
use App\Services\LoginLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** A code from the phone after the password, for whoever wants it. */
class TwoStepLoginTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function code(User $user, int $later = 0): string
    {
        return app(TwoStep::class)->code($user->fresh()->two_factor_secret, intdiv(now()->timestamp, 30) + $later);
    }

    /** @return list<string> recovery codes */
    private function connect(User $user): array
    {
        $this->actingAs($user)->post(route('password.two-step.start'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->get(route('password.two-step'))->assertInertia(fn ($p) => $p->component('Auth/TwoStep')->where('on', false)->where('secret', $user->fresh()->two_factor_secret));
        $this->post(route('password.two-step.confirm'), ['code' => $this->code($user)])->assertSessionHasNoErrors();
        $codes = session('recovery_codes');
        $this->post(route('logout'));
        $this->travel(2)->minutes(); // a code works once

        return $codes;
    }

    private function password(User $user, string $password = 'password')
    {
        return $this->post(route('login.submit'), ['login' => $user->username, 'password' => $password]);
    }

    public function test_the_password_alone_is_not_enough_any_more(): void
    {
        $this->connect($this->owner);
        $this->password($this->owner)->assertRedirect(route('login.code'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login.code'))->assertOk();

        $code = $this->code($this->owner);
        $this->post(route('login.code.check'), ['code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner);
        $this->post(route('logout'));

        $this->password($this->owner);
        $this->post(route('login.code.check'), ['code' => $code])->assertSessionHasErrors('code'); // used already
        $this->assertGuest();
    }

    public function test_without_it_nothing_changes(): void
    {
        $this->password($this->owner)->assertRedirect();
        $this->assertAuthenticatedAs($this->owner);
        $this->post(route('logout'));
        $this->get(route('login.code'))->assertRedirect(route('login'));
        $this->post(route('login.code.check'), ['code' => '123456'])->assertRedirect(route('login'));
    }

    public function test_wrong_codes_lock_and_the_right_password_does_not_give_new_tries(): void
    {
        $this->setSetting('security.max_failed_attempts', 3);
        $this->connect($this->owner);
        foreach ([1, 2] as $i) {
            $this->password($this->owner);
            $this->post(route('login.code.check'), ['code' => 'wrong'])->assertSessionHasErrors('code');
        }
        $this->password($this->owner);
        $this->post(route('login.code.check'), ['code' => 'wrong'])->assertRedirect(route('login'));
        $this->assertNotNull($this->owner->fresh()->locked_at);
        $this->password($this->owner)->assertSessionHas('error');
        $this->get(route('login.code'))->assertRedirect(route('login'));
    }

    public function test_a_recovery_code_works_once(): void
    {
        [$code] = $this->connect($this->owner);
        $this->password($this->owner);
        $this->post(route('login.code.check'), ['code' => strtoupper($code)])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner);
        $this->post(route('logout'));
        $this->password($this->owner);
        $this->post(route('login.code.check'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertCount(7, $this->owner->fresh()->recovery_codes);
    }

    public function test_the_wait_for_a_code_ends_and_a_link_does_not_go_around_it(): void
    {
        $this->connect($this->owner);
        $this->password($this->owner);
        $this->travel(11)->minutes();
        $this->post(route('login.code.check'), ['code' => $this->code($this->owner)])->assertRedirect(route('login'));
        $this->assertGuest();

        $token = app(LoginLinkService::class)->create($this->owner, now()->addDay());
        $this->post(route('welcome.store', $token), ['password' => 'My-own-pass-9', 'password_confirmation' => 'My-own-pass-9'])->assertRedirect(route('login.code'));
        $this->assertGuest();
        $this->post(route('login.code.check'), ['code' => $this->code($this->owner)]);
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_changing_it_asks_for_the_password(): void
    {
        $this->actingAs($this->owner)->post(route('password.two-step.start'), ['password' => 'guess'])->assertSessionHasErrors('password');
        $this->assertNull($this->owner->fresh()->two_factor_secret);
        $this->connect($this->owner);
        $this->actingAs($this->owner->fresh())->post(route('password.two-step.off'), ['password' => 'guess'])->assertSessionHasErrors('password');
        $this->assertNotNull($this->owner->fresh()->two_factor_confirmed_at);
        $this->post(route('password.two-step.off'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull($this->owner->fresh()->two_factor_secret);
    }

    public function test_a_lost_phone_is_helped_by_somebody_who_may_and_nobody_else(): void
    {
        $manager = $this->person('Manager');
        $cashier = $this->person('Cashier');
        $this->connect($this->owner);
        $this->connect($cashier);
        $this->actingAs($manager)->post(route('auth.users.two-step-off', $this->owner))->assertForbidden();
        $this->assertNotNull($this->owner->fresh()->two_factor_confirmed_at);
        $this->post(route('auth.users.two-step-off', $cashier))->assertSessionHas('success');
        $this->assertNull($cashier->fresh()->two_factor_confirmed_at);
        $this->assertSame(1, AuditLog::where('action', 'user.two_step_off')->count());

        Artisan::call('people:two-step-off', ['username' => $this->owner->username]);
        $this->assertNull($this->owner->fresh()->two_factor_confirmed_at);
    }

    public function test_the_secret_never_leaves_and_a_moved_shop_locks_nobody_out(): void
    {
        $this->connect($this->owner);
        $secret = $this->owner->fresh()->two_factor_secret;
        $page = $this->actingAs($this->owner->fresh())->get(route('dashboard'))->getContent();
        $this->assertStringNotContainsString($secret, $page);
        $this->assertStringNotContainsString('two_factor_secret', $page);
        $this->assertStringNotContainsString('recovery_codes', $page);
        $this->assertStringNotContainsString($secret, AuditLog::all()->toJson());

        // Locked with the key of another server: unreadable here.
        DB::table('auth_users')->where('id', $this->owner->id)->update(['two_factor_secret' => 'from-another-server']);
        app(TwoStep::class)->forgetEverybody();
        $this->post(route('logout'));
        $this->password($this->owner);
        $this->assertAuthenticatedAs($this->owner);
    }
}
