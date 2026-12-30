<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\SignIn;
use App\Models\User;
use App\Models\WorkAccount;
use App\Services\AuditLogService;
use App\Services\ForgetCustomer;
use App\Services\Health\HealthCheckRunner;
use App\Services\Safety\AuditChain;
use App\Services\Safety\ClearOld;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Phase 18.7: signing in, places, work accounts, the sealed record and what is cleared (10.17). */
class SafetyTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private const ISSUER = 'https://1.1.1.1/org';

    private function signIn(User $user)
    {
        return $this->post(route('login.submit'), ['login' => $user->username, 'password' => 'password']);
    }

    public function test_whoever_must_have_a_phone_code_connects_it_first(): void
    {
        $cashier = $this->person('Cashier');
        $this->setSetting('security.two_step_for', 'managers');
        $this->actingAs($cashier)->get(route('sales.pos'))->assertOk();
        $this->actingAs($this->owner)->get(route('my-business.overview'))->assertRedirect(route('password.two-step'));
        $this->getJson(route('my-business.overview'))->assertStatus(403);
        $this->get(route('password.two-step'))->assertOk()->assertInertia(fn ($p) => $p->where('must', true));
        $this->setSetting('security.two_step_for', 'everybody');
        $this->actingAs($cashier)->get(route('sales.pos'))->assertRedirect(route('password.two-step'));
        $this->owner->forceFill(['two_factor_secret' => 'ABC', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->owner)->get(route('my-business.overview'))->assertOk();
        $this->post(route('password.two-step.off'), ['password' => 'password'])->assertSessionHas('error'); // not while it is asked for
        $this->assertNotNull($this->owner->fresh()->two_factor_confirmed_at);
    }

    public function test_the_oldest_place_is_signed_out_and_so_is_whoever_does_nothing(): void
    {
        $this->setSetting('security.most_places', 1);
        $this->setSetting('security.idle_minutes', 30);
        $this->signIn($this->owner);
        $first = SignIn::firstOrFail();
        $this->get(route('my-business.overview'))->assertOk();
        SignIn::create(['user_id' => $this->owner->id, 'seen_at' => now()]);
        app()->forgetScopedInstances();
        $first->update(['ended_at' => now(), 'ended_why' => 'too many places']);
        $this->get(route('my-business.overview'))->assertRedirect(route('login'))->assertSessionHas('error', 'You signed in somewhere else, so you are signed out here.');
        $this->assertGuest();

        $this->signIn($this->owner);
        $this->assertSame(1, SignIn::whereNull('ended_at')->count()); // the other one is ended
        $this->travel(20)->minutes();
        $this->get(route('my-business.overview'))->assertOk();
        $this->travel(20)->minutes();
        $this->get(route('my-business.overview'))->assertOk();
        $this->travel(31)->minutes();
        $this->get(route('my-business.overview'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_somebody_ends_only_their_own_places(): void
    {
        $this->signIn($this->owner);
        $other = SignIn::create(['user_id' => $this->owner->id, 'seen_at' => now()]);
        $theirs = SignIn::create(['user_id' => $this->person('Cashier')->id, 'seen_at' => now()]);
        $this->get(route('password.two-step'))->assertInertia(fn ($p) => $p->has('places', 2));
        $this->post(route('password.places.end', $theirs))->assertNotFound();
        $this->post(route('password.places.end', $other))->assertSessionHas('success');
        $this->assertNotNull($other->fresh()->ended_at);
        $this->assertNull($theirs->fresh()->ended_at);
    }

    public function test_head_office_screens_open_only_at_the_office_and_nobody_locks_themselves_out(): void
    {
        $save = fn (string $list) => $this->actingAs($this->owner)->put(route('admin.password-policy.update'), ['values' => ['security.office_addresses' => $list]]);
        $save('8.8.8.8')->assertSessionHasErrors('values.security.office_addresses');
        $save("127.0.0.0/8\nhome")->assertSessionHasErrors('values.security.office_addresses');
        $save("127.0.0.0/8\n8.8.8.8")->assertSessionHasNoErrors();
        $this->get(route('finance.today'))->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '9.9.9.9']);
        $this->get(route('finance.today'))->assertRedirect(route('dashboard'))->assertSessionHas('error');
        $this->get(route('sales.pos'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
        $this->artisan('people:office-addresses-off')->assertSuccessful();
        $this->get(route('finance.today'))->assertOk();
    }

    /** The other side of the work account. */
    private function service(array $says): void
    {
        Http::swap(new Factory);
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/go', 'token_endpoint' => self::ISSUER.'/token']),
            self::ISSUER.'/token' => fn () => Http::response(['id_token' => 'x.'.rtrim(strtr(base64_encode(json_encode($says + ['iss' => self::ISSUER, 'aud' => 'us', 'exp' => now()->addMinute()->timestamp, 'nonce' => session('test.nonce'), 'sub' => 'person-1', 'email' => $this->owner->email])), '+/', '-_'), '=').'.y']),
        ]);
    }

    private function comeBack(array $says = [], ?string $state = null)
    {
        $this->post(route('logout'));
        $this->service($says);
        $to = $this->get(route('login.work'))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $asked);
        $this->assertSame(['us', 'S256', 'code'], [$asked['client_id'], $asked['code_challenge_method'], $asked['response_type']]);
        session(['test.nonce' => $asked['nonce']]);

        return $this->get(route('login.work.back', ['code' => 'c', 'state' => $state ?? $asked['state']]));
    }

    public function test_people_sign_in_with_their_work_account(): void
    {
        $this->get(route('login.work'))->assertNotFound();
        $this->service([]);
        $data = ['name' => 'Microsoft', 'issuer' => self::ISSUER.'/', 'client_id' => 'us', 'client_secret' => 'geheim', 'only' => true];
        $this->actingAs($this->person('Admin'))->put(route('admin.password-policy.work-account'), $data)->assertForbidden();
        $this->actingAs($this->owner)->put(route('admin.password-policy.work-account'), $data)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('geheim', DB::table('work_accounts')->value('client_secret').AuditLog::all()->toJson());
        $this->get(route('admin.password-policy.index'))->assertOk()->assertInertia(fn ($p) => $p->where('workAccount.now.client_id', 'us')->missing('workAccount.now.client_secret'));

        $this->setSetting('security.two_step_for', 'everybody'); // their own service asks already
        $this->comeBack()->assertRedirect();
        $this->assertAuthenticatedAs($this->owner);
        $this->get(route('my-business.overview'))->assertOk();
        Http::assertSent(fn ($r) => ! str_ends_with($r->url(), '/token') || (strlen($r['code_verifier']) === 64 && $r['client_secret'] === 'geheim'));
        $this->assertNotNull($this->owner->fresh()->work_account_id);

        // From now on the number counts: another account that takes over the address does not get in.
        $this->comeBack(['sub' => 'person-2'])->assertRedirect(route('login'));
        $this->assertGuest();
        foreach ([['aud' => 'others'], ['iss' => 'https://1.1.1.1/other'], ['exp' => now()->subHour()->timestamp], ['nonce' => 'old'], ['sub' => 'x', 'email' => 'nobody@example.com'], ['sub' => 'x', 'email_verified' => false]] as $bad) {
            $this->comeBack($bad)->assertRedirect(route('login'))->assertSessionHas('error');
            $this->assertGuest();
        }
        $this->comeBack([], 'made-up')->assertRedirect(route('login'));
        $this->assertGuest();

        $cashier = $this->person('Cashier');
        $this->signIn($cashier)->assertSessionHas('error');
        $this->assertGuest();
        $this->owner->update(['status' => 'inactive']);
        $this->comeBack()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->owner->update(['status' => 'active']);
        $this->signIn($this->owner); // the day the service is down
        $this->assertAuthenticatedAs($this->owner);
        $this->setSetting('security.two_step_for', 'nobody');
        $this->delete(route('admin.password-policy.work-account.destroy'));
        $this->assertSame(0, WorkAccount::count());
    }

    private function verdict(): string
    {
        return collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->map(fn ($r) => (array) $r)->firstWhere('key', 'audit_chain')['status'];
    }

    public function test_the_system_check_sees_that_somebody_changed_the_record(): void
    {
        $audit = app(AuditLogService::class);
        foreach (range(1, 6) as $n) {
            $audit->record('test.done', $this->customer, ['b' => $n, 'a' => ['y' => 1, 'x' => 2.5]], ['a' => 'é'], "Line {$n}");
        }
        $chain = app(AuditChain::class);
        $this->assertGreaterThanOrEqual(6, $chain->seal());
        $this->assertSame(0, $chain->seal());
        $this->assertSame([], $chain->check()['wrong']);
        $this->assertSame('ok', $this->verdict());
        $ids = AuditLog::where('action', 'test.done')->pluck('id')->all();
        $broken = function (callable $do, string $says) use ($chain) {
            DB::beginTransaction();
            $last = Cache::get(AuditChain::LAST);
            $do();
            $this->assertStringContainsString($says, implode(' ', $chain->check()['wrong']));
            $this->assertSame('fail', $this->verdict());
            DB::rollBack();
            Cache::forever(AuditChain::LAST, $last);
        };
        $broken(fn () => DB::table('audit_logs')->where('id', $ids[2])->update(['note' => 'Nothing']), "Line {$ids[2]} was changed.");
        $broken(fn () => DB::table('audit_logs')->where('id', $ids[2])->delete(), "Line {$ids[2]} was taken out.");
        $broken(function () use ($ids) {
            DB::table('audit_logs')->where('id', $ids[2])->delete();
            DB::table('audit_links')->where('audit_log_id', $ids[2])->delete();
        }, 'are gone');
        $broken(function () use ($ids) {
            DB::table('audit_logs')->where('id', '>=', $ids[4])->delete();
            DB::table('audit_links')->where('audit_log_id', '>=', $ids[4])->delete();
        }, 'cut off');
        // The whole chain made anew by somebody who has the database, not the key.
        $broken(function () use ($chain, $ids) {
            DB::table('audit_logs')->where('id', $ids[2])->update(['note' => 'Nothing']);
            $seal = DB::table('audit_links')->whereNotNull('seal')->first();
            DB::table('audit_links')->delete();
            $chain->seal();
            DB::table('audit_links')->whereNotNull('seal')->update(['seal' => $seal->seal]);
        }, 'not ours');
        $this->assertSame([], $chain->check()['wrong']);

        // Cut off, and the next link is made: it stays visible.
        DB::table('audit_logs')->where('id', '>=', $ids[4])->delete();
        DB::table('audit_links')->where('audit_log_id', '>=', $ids[4])->delete();
        $chain->seal();
        $this->assertSame([], $chain->check()['wrong']);
        $this->assertSame('warn', $this->verdict());
    }

    public function test_details_removed_on_request_and_old_lines_that_were_cleared_are_no_fault(): void
    {
        $this->customer->update(['phone' => '0830000000']);
        app(AuditLogService::class)->record('test.old', note: 'Long ago');
        $chain = app(AuditChain::class);
        $chain->seal();
        app(ForgetCustomer::class)->forget($this->customer, $this->owner->id);
        $chain->seal();
        $this->assertSame([], $chain->check()['wrong']);

        $this->travel(6)->years();
        app(AuditLogService::class)->record('test.new', note: 'Now');
        $chain->seal();
        $this->setSetting('keep.audit_years', 5);
        $this->assertGreaterThan(0, app(ClearOld::class)->work()['audit']);
        $chain->seal();
        $this->assertSame(0, AuditLog::where('action', 'test.old')->count());
        $this->assertSame(1, AuditLog::where('action', 'test.new')->count());
        $said = $chain->check();
        $this->assertSame([], $said['wrong']);
        $this->assertGreaterThan(0, $said['cleared']);
        DB::table('audit_logs')->where('action', 'test.new')->delete();
        $this->assertNotSame([], $chain->check()['wrong']);
    }

    public function test_only_customers_who_no_longer_come_lose_their_details_and_nothing_goes_unasked(): void
    {
        $gone = Customer::create(['customer_number' => 'C-1', 'type' => 'individual', 'name' => 'Gone', 'phone' => '0821', 'payment_terms_days' => 0, 'credit_limit' => 0]);
        $this->travel(4)->years();
        $this->sale($this->north, 1); // the account customer still comes
        $this->assertSame(['audit' => 0, 'sends' => 0, 'customers' => 0], app(ClearOld::class)->work());
        $this->actingAs($this->owner)->postJson(route('admin.password-policy.would-go'), ['years' => ['customers' => 3]])->assertOk()->assertJsonPath('customers', 1);
        $this->assertSame('0821', $gone->fresh()->phone);
        $this->put(route('admin.password-policy.update'), ['values' => ['keep.customers_years' => 1]])->assertSessionHasErrors();
        $this->put(route('admin.password-policy.update'), ['values' => ['keep.customers_years' => 3]])->assertSessionHasNoErrors();
        $this->artisan('safety:work --night')->assertSuccessful();
        $this->assertNull($gone->fresh()->phone);
        $this->assertSame('0821112222', $this->customer->fresh()->phone);
        $this->assertSame([], app(AuditChain::class)->check()['wrong']);
    }
}
