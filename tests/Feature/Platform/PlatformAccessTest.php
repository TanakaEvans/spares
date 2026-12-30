<?php

namespace Tests\Feature\Platform;

use App\Models\Customer;
use App\Models\User;
use App\Platform\Models\Business;
use App\Platform\Models\Partner;
use App\Platform\Models\PlatformApproval;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformUser;
use App\Platform\Services\StaffService;
use App\Platform\Services\TwoStep;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Support\ConsoleLogin;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** Who may open our console, and that it and the shops never mix (docs/product/11 §11.2). */
class PlatformAccessTest extends TestCase
{
    use ConsoleLogin;
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        Mail::fake();
        $this->makeShops(false);
    }

    public function test_the_first_visit_needs_a_password_and_a_phone_and_the_next_one_both_again(): void
    {
        $path = parse_url(app(StaffService::class)->add('Thabo', 'thabo@ours.test', 'owner'), PHP_URL_PATH);
        $this->get($this->console($path))->assertOk()->assertInertia(fn ($p) => $p->component('Invite', false)->where('valid', true));
        $user = PlatformUser::firstOrFail();
        $code = fn (int $ahead = 0) => app(TwoStep::class)->code($user->refresh()->two_factor_secret, intdiv(now()->timestamp, 30) + $ahead);

        $good = ['password' => 'Long-password-1', 'password_confirmation' => 'Long-password-1'];
        $this->post($this->console($path), $good + ['code' => '000000x'])->assertSessionHasErrors('code');
        $this->post($this->console($path), $good + ['code' => $code()])->assertRedirect(rtrim($this->console(), '/'))->assertSessionHas('recovery_codes');
        $this->get($this->console($path))->assertInertia(fn ($p) => $p->where('valid', false));
        $this->post($this->console('logout'));

        $this->post($this->console('login'), ['email' => 'thabo@ours.test', 'password' => 'Long-password-1'])->assertRedirect($this->console('login/code'));
        $this->get($this->console())->assertRedirect($this->console('login'));
        $this->post($this->console('login/code'), ['code' => $code()])->assertSessionHasErrors('code'); // used already
        $this->post($this->console('login/code'), ['code' => $code(1)])->assertRedirect(rtrim($this->console(), '/'));
        $this->get($this->console())->assertOk()->assertInertia(fn ($p) => $p->component('Today', false));
    }

    public function test_five_wrong_passwords_close_the_door(): void
    {
        $user = $this->staff();
        foreach (range(1, 5) as $i) {
            $this->post($this->console('login'), ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post($this->console('login'), ['email' => $user->email, 'password' => 'Long-password-1'])->assertSessionHasErrors('email');
        $this->travel(16)->minutes();
        $this->post($this->console('login'), ['email' => $user->email, 'password' => 'Long-password-1'])->assertRedirect($this->console('login/code'));
    }

    public function test_a_shop_login_does_not_open_the_console_and_a_console_login_opens_no_shop(): void
    {
        $this->signIn($this->alpha);
        $this->get($this->console())->assertRedirect($this->console('login'));
        $this->post($this->console('login'), ['email' => $this->alpha->contact_email, 'password' => 'Correct-horse-1']);
        $this->get($this->console('login/code'))->assertRedirect($this->console('login'));
        $this->get($this->at($this->alpha, 'businesses'))->assertNotFound();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->asStaff($this->staff());
        $this->get($this->at($this->alpha, 'dashboard'))->assertRedirect();
        $this->get($this->console('dashboard'))->assertNotFound();
    }

    public function test_every_console_page_opens_for_the_owner_and_each_role_gets_only_its_own(): void
    {
        $this->subscribe($this->alpha);
        $this->alpha->update(['service_percent' => 99, 'service_since' => today()]); // it has a report
        $partner = Partner::create(['name' => 'Agent', 'code' => 'agent', 'commission_pct' => 20, 'active' => true]);
        $people = ['owner' => $this->staff(), 'billing' => $this->staff('billing'), 'support' => $this->staff('support'), 'technical' => $this->staff('technical'), 'partner' => $this->staff('partner', $partner->id)];
        $pages = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'platform.console.') && in_array('GET', $r->methods(), true))
            ->reject(fn ($r) => preg_match('/console\.(login|code|invite|money\.pdf|money\.export|partner\.home)/', $r->getName()));
        $this->assertGreaterThan(12, $pages->count());
        foreach ($people as $role => $user) {
            foreach ($pages as $page) {
                $name = substr($page->getName(), 17);
                $this->asStaff($user)->get($this->console(str_replace('{business}', $this->alpha->id, $page->uri())))->assertStatus($user->may($name) ? 200 : 403);
            }
        }
        $this->assertFalse($people['billing']->may('businesses.pause'));
        $this->assertFalse($people['support']->may('money.index'));
        $this->asStaff($people['partner'])->get($this->console('partner'))->assertOk();
    }

    public function test_an_action_needs_a_reason_and_is_written_down(): void
    {
        $this->subscribe($this->alpha);
        $this->asStaff($this->staff());
        $url = $this->console("businesses/{$this->alpha->id}/pause");
        $this->post($url)->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'Asked by phone'])->assertSessionHasNoErrors();
        $log = PlatformAuditLog::where('event', 'business.paused')->firstOrFail();
        $this->assertSame('Asked by phone', $log->reason);
        $this->assertSame($this->alpha->id, $log->business_id);
    }

    public function test_only_the_owner_role_gives_a_big_discount(): void
    {
        $this->subscribe($this->alpha);
        $give = fn (PlatformUser $u, $pct) => $this->asStaff($u)->post($this->console("businesses/{$this->alpha->id}/discount"), ['percent' => $pct, 'months' => 3, 'reason' => 'x']);
        $billing = $this->staff('billing');
        $give($billing, 50)->assertSessionHasErrors('percent');
        $give($billing, 10)->assertSessionHasNoErrors();
        $give($this->staff(), 50)->assertSessionHasNoErrors();
    }

    public function test_a_partner_sees_only_their_own_shops(): void
    {
        $partner = Partner::create(['name' => 'Agent', 'code' => 'agent', 'commission_pct' => 20, 'active' => true]);
        $this->subscribe($this->alpha)->update(['partner_id' => $partner->id]);
        $this->subscribe($this->beta);
        $this->asStaff($this->staff('partner', $partner->id));
        $this->get($this->console('partner'))->assertOk()->assertSee('AlphaWORD')->assertDontSee('BetaWORD');
        $this->get($this->console('businesses'))->assertForbidden();
        $this->get($this->console("businesses/{$this->beta->id}"))->assertForbidden();
    }

    public function test_deleting_needs_a_closed_shop_time_passed_and_a_second_person(): void
    {
        $sub = $this->subscribe($this->alpha);
        [$one, $two] = [$this->staff(), $this->staff()];
        $ask = fn () => $this->asStaff($one)->post($this->console("businesses/{$this->alpha->id}/approval"), ['kind' => 'erase', 'reason' => 'Closed']);
        $ask();
        $sub->update(['closed_on' => today()->subDays(30), 'cancel_on' => today()->subDays(31)]);
        $ask();
        $this->assertSame(0, PlatformApproval::count());
        $sub->update(['closed_on' => today()->subDays(91)]);
        $ask();
        $approval = PlatformApproval::firstOrFail();

        $this->asStaff($one)->post($this->console("approvals/{$approval->id}"), ['agree' => true])->assertSessionHas('error');
        $this->assertTrue(Business::whereKey($this->alpha->id)->exists());
        $this->asStaff($two)->post($this->console("approvals/{$approval->id}"), ['agree' => true])->assertSessionHas('success');
        $this->assertFalse(Business::whereKey($this->alpha->id)->exists());
        $this->beta->within(fn () => $this->assertSame(1, User::count()));
    }

    public function test_the_console_shows_no_figures_from_a_shop(): void
    {
        $this->alpha->within(fn () => Customer::create(['customer_number' => 'C1', 'type' => 'business', 'name' => 'SECRETCUSTOMER', 'payment_terms_days' => 0, 'credit_limit' => 0]));
        $this->subscribe($this->alpha);
        $this->asStaff($this->staff())->get($this->console("businesses/{$this->alpha->id}"))->assertOk()->assertDontSee('SECRETCUSTOMER');
    }
}
