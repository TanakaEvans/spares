<?php

namespace Tests\Feature\Platform;

use App\Models\AuditLog;
use App\Models\User;
use App\Platform\Models\Business;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\Partner;
use App\Platform\Models\Signup;
use App\Platform\Models\SupportVisit;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\SubscriptionService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\ConsoleLogin;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** A stranger starts a shop; a shop asks for help and lets us in (docs/product/11 §11.9–11.10). */
class SignupAndHelpTest extends TestCase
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

    private function form(array $more = []): array
    {
        return $more + ['country' => 'ZA', 'business_name' => 'Naledi Motor Spares', 'slug' => 'naledi', 'owner_name' => 'Naledi', 'email' => 'naledi@example.test', 'type' => 'spares',
            'plan_id' => $this->plan('starter')->id, 'terms' => '1', 'stamp' => Crypt::encryptString((string) now()->subMinute()->timestamp)];
    }

    private function open(): void
    {
        foreach (['terms' => 'Our terms', 'privacy' => 'Our notice', 'terms_version' => '1', 'signup_open' => '1'] as $k => $v) {
            app(PlatformRules::class)->set('detail', $k, $v);
        }
    }

    public function test_the_public_pages_open_and_sign_up_is_closed_until_we_open_it(): void
    {
        $this->plan('starter');
        foreach (['', 'terms', 'privacy', 'find', 'signup'] as $page) {
            $this->get($this->site($page))->assertOk();
        }
        $this->post($this->site('signup'), $this->form())->assertNotFound();
        $this->asStaff($this->staff())->post($this->console('rules'), ['details' => ['signup_open' => true], 'reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('0', app(PlatformRules::class)->detail('signup_open'), 'not without terms');
    }

    public function test_a_stranger_signs_up_and_gets_a_shop_once(): void
    {
        $this->open();
        $partner = Partner::create(['name' => 'Agent', 'code' => 'agent', 'commission_pct' => 20, 'active' => true]);
        $this->get($this->site('join/agent'))->assertRedirect();
        $this->post($this->site('signup'), $this->form())->assertSessionHas('done');
        $signup = Signup::sole();
        $this->assertSame(['1', $partner->id], [$signup->terms_version, $signup->partner_id]);
        $this->assertFalse(Business::where('slug', 'naledi')->exists(), 'nothing before the email is proved');

        $token = Str::random(48);
        $signup->update(['token_hash' => hash('sha256', $token)]);
        $this->get($this->site("signup/{$token}"))->assertOk()->assertSee('Naledi Motor Spares');
        $this->assertStringContainsString('/welcome/', $this->post($this->site("signup/{$token}"))->headers->get('Location'));
        $this->post($this->site("signup/{$token}"));
        $shop = Business::where('slug', 'naledi')->sole();
        $sub = app(SubscriptionService::class)->for($shop->id);
        $this->assertSame(['trial', 'starter', $partner->id], [$sub->status, $sub->planVersion->plan->key, $sub->partner_id]);
        $shop->within(fn () => $this->assertSame('spares', app(SettingsService::class)->get('business.type')));
    }

    public function test_robots_rude_names_taken_addresses_and_throw_away_mail_are_refused(): void
    {
        $this->open();
        foreach ([
            'email' => [['website' => 'http://spam'], ['stamp' => Crypt::encryptString((string) now()->timestamp)], ['stamp' => 'x'], ['email' => 'a@mailinator.com']],
            'slug' => [['slug' => 'alpha'], ['slug' => 'admin'], ['slug' => 'ab']],
            'business_name' => [['business_name' => 'Porn Spares']],
            'terms' => [['terms' => null]],
        ] as $field => $cases) {
            foreach ($cases as $case) {
                $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)->post($this->site('signup'), $this->form($case))->assertSessionHasErrors($field);
            }
        }
        $this->assertSame(0, Signup::count());
    }

    public function test_help_reaches_us_and_the_answer_comes_back(): void
    {
        $this->subscribe($this->alpha);
        $this->signIn($this->alpha);
        $this->post($this->at($this->alpha, 'help/ask'), ['message' => 'The slip is too wide', 'screen' => 'sales.pos'])->assertRedirect();
        $request = HelpRequest::sole();
        $this->asStaff($this->staff('support'))->post($this->console("help/{$request->id}"), ['answer' => 'Choose 80 mm'])->assertRedirect();
        $this->assertSame('answered', $request->fresh()->status);
        $this->signIn($this->alpha);
        $this->get($this->at($this->alpha, 'help/ask'))->assertOk()->assertSee('Choose 80 mm');
        $this->signIn($this->beta);
        $this->get($this->at($this->beta, 'help/ask'))->assertOk()->assertDontSee('Choose 80 mm');
    }

    public function test_support_comes_in_only_with_permission_for_a_time_and_everything_is_recorded(): void
    {
        \App\Platform\Models\BusinessException::create(['business_id' => $this->alpha->id, 'kind' => 'limit', 'key' => 'users', 'value' => '1', 'reason' => 'full plan']);
        $this->subscribe($this->alpha);
        $helper = $this->staff('support');
        $enter = fn () => $this->asStaff($helper)->withHeaders(['X-Inertia' => 'true'])->post($this->console("businesses/{$this->alpha->id}/enter"));
        $this->assertNull($enter()->headers->get('X-Inertia-Location'), 'not without a yes');
        $this->flushHeaders();

        $this->post($this->console("businesses/{$this->alpha->id}/ask-access"), ['reason' => 'Fix the VAT return'])->assertRedirect();
        $this->signIn($this->alpha);
        $this->post($this->at($this->alpha, 'my-business/support'), ['hours' => 1, 'visit_id' => SupportVisit::sole()->id])->assertRedirect();
        $this->assertTrue(SupportVisit::sole()->isOpen());

        $door = $enter()->headers->get('X-Inertia-Location');
        $this->flushHeaders();
        $this->assertStringStartsWith($this->at($this->alpha, 'support/enter/'), $door);
        $this->get(str_replace('alpha.', 'beta.', $door))->assertNotFound();
        $this->get($door)->assertRedirect($this->at($this->alpha, 'dashboard'));
        $this->get($door)->assertNotFound(); // once

        $this->get($this->at($this->alpha, 'sales/invoices'))->assertOk()->assertInertia(fn ($p) => $p->where('platform.visit.until', fn ($u) => $u !== null)->where('platform.owner', null));
        $this->get($this->at($this->alpha, 'my-business/support'))->assertForbidden();
        $this->post($this->at($this->alpha, 'suppliers'), ['name' => 'X']);
        $this->alpha->within(function () {
            $this->assertTrue(AuditLog::where('action', 'support.entered')->exists());
            $this->assertTrue(AuditLog::where('action', 'support.action')->exists());
        });

        $this->travel(61)->minutes();
        $this->get($this->at($this->alpha, 'sales/invoices'))->assertRedirect($this->at($this->alpha, 'login'));
        $this->alpha->within(fn () => $this->assertSame('inactive', User::where('is_support', true)->value('status')));
        $this->post($this->at($this->alpha, 'login'), ['login' => 'sparespro.support', 'password' => 'x']);
        $this->assertGuest('web');
    }
}
