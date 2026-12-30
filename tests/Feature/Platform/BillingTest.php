<?php

namespace Tests\Feature\Platform;

use App\Exceptions\LimitReachedException;
use App\Models\Branch;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Addon;
use App\Platform\Models\PaymentMethod;
use App\Platform\Models\PlatformBankLine;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\PlatformPayment;
use App\Platform\Models\UsageSnapshot;
use App\Platform\Services\BillingService;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\SubscriptionService;
use App\Services\EntitlementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ConsoleLogin;
use Tests\Support\FakeGateway;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** Plans, invoices, payments and what a shop may do when it is behind (docs/product/11 §11.3–11.8). */
class BillingTest extends TestCase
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
        $this->travelTo('2027-01-01 09:00:00');
    }

    private function subs(): SubscriptionService
    {
        return app(SubscriptionService::class);
    }

    private function billing(): BillingService
    {
        return app(BillingService::class);
    }

    /** Every night from now until that day, as the server does. */
    private function nightsTo(string $day): void
    {
        while (today()->toDateString() < $day) {
            $this->travelTo(today()->addDay()->setTime(5, 30));
            $this->assertSame([], $this->billing()->daily()['faults']);
        }
    }

    public function test_trial_invoice_late_limited_paused_and_back_at_once_when_paid(): void
    {
        $sub = $this->subscribe($this->alpha);
        $this->assertSame('trial', $sub->status);
        $this->nightsTo('2027-01-08');
        $invoice = PlatformInvoice::where('business_id', $this->alpha->id)->sole();
        $this->assertSame(['2027-01-15', '2027-01-15', '2027-02-14'], [$invoice->due_on->toDateString(), $invoice->period_from->toDateString(), $invoice->period_to->toDateString()]);

        foreach (['2027-01-14' => 'trial', '2027-01-15' => 'active', '2027-01-16' => 'late', '2027-01-29' => 'limited', '2027-03-01' => 'paused'] as $day => $status) {
            $this->nightsTo($day);
            $this->assertSame($status, $sub->fresh()->status, $day);
        }
        $owing = round(PlatformInvoice::where('status', 'open')->get()->sum(fn ($i) => $i->owing()), 2);
        $this->billing()->pay($this->alpha->id, $owing, 'transfer');
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame('active', $this->alpha->within(fn () => app(EntitlementService::class)->status()));
    }

    public function test_running_the_night_twice_makes_no_second_invoice(): void
    {
        $this->subscribe($this->alpha);
        $this->nightsTo('2027-01-08');
        $this->billing()->daily();
        $this->billing()->daily();
        $this->assertSame(1, PlatformInvoice::count());
    }

    public function test_limited_sells_and_reads_but_does_not_order_and_the_till_hears_nothing_while_late(): void
    {
        $this->subscribe($this->alpha);
        $this->nightsTo('2027-01-16');
        $this->signIn($this->alpha);
        $this->get($this->at($this->alpha, 'dashboard'))->assertInertia(fn ($p) => $p->where('platform.status', 'late')->where('platform.owner.owing', fn ($n) => $n > 0));

        $this->nightsTo('2027-01-29');
        $this->get($this->at($this->alpha, 'purchasing/orders'))->assertOk();
        $this->post($this->at($this->alpha, 'suppliers'), ['name' => 'New'])->assertSessionHas('error');
        // The till reaches its own checks (an empty sale), not our stop.
        $this->post(route('sales.pos.store', [], false) ? $this->at($this->alpha, route('sales.pos.store', [], false)) : '', [])->assertSessionHasErrors();

        $this->nightsTo('2027-03-01');
        $this->get($this->at($this->alpha, 'purchasing/orders'))->assertOk();
        $this->post($this->at($this->alpha, route('sales.pos.store', [], false)), [])->assertSessionHas('error');
    }

    public function test_the_amount_vat_and_numbers(): void
    {
        app(PlatformRules::class)->set('detail', 'vat_number', '4123456789');
        foreach ([$this->alpha, $this->beta] as $shop) {
            $this->subscribe($shop);
        }
        $this->nightsTo('2027-01-08');
        $all = PlatformInvoice::orderBy('id')->get();
        $this->assertSame(['INV-000001', 'INV-000002'], $all->pluck('number')->all());
        $price = (float) $this->plan('business')->current()->price_month;
        $this->assertSame($price, (float) $all[0]->subtotal);
        $this->assertSame(round($price * 0.15, 2), (float) $all[0]->vat);
        $this->assertSame(round($price * 1.15, 2), (float) $all[0]->total);

        // Our currency is a rule of ours; an invoice made before keeps the one it was made in.
        app(PlatformRules::class)->set('detail', 'currency', 'R');
        $paper = view('platform.invoice', ['invoice' => $all[0]->fresh()])->render();
        $this->assertStringContainsString('US$ '.number_format((float) $all[0]->total, 2, '.', ' '), $paper);
        $this->assertSame('R 1 200.50', app(PlatformRules::class)->money(1200.5));
    }

    public function test_bigger_plan_now_for_the_days_left_smaller_plan_later_and_a_price_change_touches_nobody(): void
    {
        $sub = $this->subscribe($this->alpha, 'starter');
        $this->nightsTo('2027-01-15');
        $this->billing()->pay($this->alpha->id, PlatformInvoice::sole()->total, 'transfer');
        [$small, $big] = [$this->plan('starter')->current(), $this->plan('business')->current()];

        $this->travelTo('2027-01-31 10:00:00'); // 15 of 31 days left
        $this->subs()->changePlan($sub->fresh(), $big, 'month');
        $extra = PlatformInvoice::latest('id')->first();
        $this->assertEqualsWithDelta(round(($big->price_month - $small->price_month) * 15 / 31, 2), $extra->subtotal, 0.01);
        $this->assertSame($big->id, $sub->fresh()->plan_version_id);

        $this->subs()->changePlan($sub->fresh(), $small, 'month');
        $this->assertSame($big->id, $sub->fresh()->plan_version_id);
        $this->nightsTo('2027-02-15');
        $this->assertSame($small->id, $sub->fresh()->plan_version_id);

        $new = $small->replicate();
        $new->fill(['version' => 2, 'price_month' => 9999])->save();
        $this->assertSame((float) $small->price_month, $this->subs()->price($sub->fresh()));
    }

    public function test_a_plan_that_is_too_small_is_refused(): void
    {
        $sub = $this->subscribe($this->alpha, 'business');
        UsageSnapshot::updateOrCreate(['business_id' => $this->alpha->id, 'taken_on' => today()], ['branches' => 9, 'users' => 1]);
        $this->expectException(RefusedException::class);
        $this->subs()->changePlan($sub, $this->plan('starter')->current(), 'month');
    }

    public function test_a_limit_stops_the_next_person_but_not_those_who_are_there(): void
    {
        $sub = $this->subscribe($this->alpha, 'starter');
        \App\Platform\Models\BusinessException::create(['business_id' => $this->alpha->id, 'kind' => 'limit', 'key' => 'users', 'value' => '2', 'reason' => 'test']);
        $this->subs()->refresh($sub);
        $this->alpha->within(function () {
            User::factory()->create(['status' => 'active']);
            try {
                User::factory()->create(['status' => 'active']);
                $this->fail('a third person was let in');
            } catch (LimitReachedException) {
            }
            User::first()->update(['name' => 'Still works']);
            $this->assertSame(2, User::count());
        });
        $this->beta->within(fn () => User::factory()->count(6)->create(['status' => 'active'])); // no plan: no limit
    }

    public function test_an_add_on_opens_its_feature_and_closes_it_at_the_end_of_the_period(): void
    {
        $sub = $this->subscribe($this->alpha, 'starter');
        $version = $sub->planVersion;
        $key = array_key_first(config('features'));
        \Illuminate\Support\Facades\DB::connection('central')->table('plan_versions')->where('id', $version->id)->update(['features' => json_encode([$key => 'addon'] + $version->features)]);
        $this->subs()->refresh($sub->fresh());
        $has = fn () => $this->alpha->within(fn () => app(EntitlementService::class)->allows($key));
        $this->assertFalse($has());

        $this->nightsTo('2027-01-15');
        $addon = Addon::create(['key' => 'x', 'name' => 'Extra', 'price_month' => 100, 'features' => [$key], 'active' => true]);
        $this->subs()->addAddon($this->subs()->for($this->alpha->id), $addon);
        $this->assertTrue($has());
        $this->subs()->removeAddon($this->subs()->for($this->alpha->id), $sub->items()->value('id'));
        $this->assertTrue($has());
        $this->nightsTo('2027-02-15');
        $this->assertFalse($has());
    }

    public function test_a_bank_statement_is_matched_once_and_what_is_over_becomes_credit(): void
    {
        $sub = $this->subscribe($this->alpha);
        $this->nightsTo('2027-01-08');
        $total = PlatformInvoice::sole()->total;
        $csv = "Bank statement\nDate,Description,Amount\n10/01/2027,EFT ".BillingService::reference($this->alpha->id).' JAN,'.($total + 50)."\n10/01/2027,Bank charges,-12.00\n11/01/2027,Somebody,75.00\n";
        $load = fn () => $this->post($this->console('money/statement'), ['file' => UploadedFile::fake()->createWithContent('bank.csv', $csv)])->assertSessionHasNoErrors();
        $this->asStaff($this->staff('billing'));
        $load();
        $load();
        $this->assertSame(2, PlatformBankLine::count());
        $line = PlatformBankLine::whereNotNull('suggested_business_id')->sole();
        $this->assertSame('2027-01-10', $line->on_date->toDateString());

        $this->post($this->console("money/lines/{$line->id}"), ['business_id' => $this->alpha->id])->assertSessionHas('success');
        $this->post($this->console("money/lines/{$line->id}"), ['business_id' => $this->alpha->id])->assertSessionHas('error');
        $this->assertSame(1, PlatformPayment::count());
        $this->assertSame('paid', PlatformInvoice::sole()->status);
        $this->assertSame(50.0, (float) $sub->fresh()->credit);
    }

    public function test_a_credit_note_undoes_an_invoice_without_changing_it(): void
    {
        $this->subscribe($this->alpha);
        $this->nightsTo('2027-01-08');
        $invoice = PlatformInvoice::sole();
        $this->asStaff($this->staff())->post($this->console("money/invoices/{$invoice->id}/credit"), ['reason' => 'Wrong plan'])->assertSessionHas('success');
        $note = PlatformInvoice::where('kind', 'credit')->sole();
        $this->assertSame([$invoice->total, $invoice->id], [$note->total, $note->credits_id]);
        $this->assertSame($invoice->total, $invoice->fresh()->total);
        $this->assertSame('credited', $invoice->fresh()->status);
        $this->get($this->console("money/invoices/{$invoice->id}"))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get($this->console('money/export?from=2027-01-01&to=2027-01-31'))->assertOk()->assertSee($note->number);
    }

    public function test_payment_messages_forged_repeated_and_genuine(): void
    {
        config(['platform.gateway' => FakeGateway::class]);
        $this->subscribe($this->alpha);
        $this->nightsTo('2027-01-08');
        $total = (float) PlatformInvoice::sole()->total;
        $send = function (array $body, ?string $sign = null) {
            $json = json_encode($body);

            return $this->call('POST', $this->site('payments/event'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sign ?? hash_hmac('sha256', $json, 'secret')], $json);
        };
        $paid = ['id' => 'e1', 'type' => 'paid', 'business' => $this->alpha->id, 'amount' => $total, 'ref' => 'r1'];
        $send($paid, 'forged')->assertForbidden();
        $this->assertSame(0, PlatformPayment::count());
        $send($paid)->assertNoContent();
        $send($paid)->assertNoContent();                      // the same message again
        $send(['id' => 'e2'] + $paid)->assertNoContent();     // the same payment under another message
        $send(['id' => 'e0', 'type' => 'failed'] + $paid)->assertNoContent(); // an older failure arriving late
        $this->assertSame(1, PlatformPayment::count());
        $this->assertSame('paid', PlatformInvoice::sole()->status);
    }

    public function test_a_card_is_tried_on_the_agreed_days_only(): void
    {
        config(['platform.gateway' => FakeGateway::class]);
        FakeGateway::$charges = [];
        $this->subscribe($this->alpha);
        PaymentMethod::create(['business_id' => $this->alpha->id, 'provider' => 'fake', 'token' => 'tok', 'label' => 'Visa 1111']);
        $this->nightsTo('2027-01-25');
        $this->billing()->daily();
        $days = collect(FakeGateway::$charges)->map(fn ($k) => substr($k, -10))->all();
        $this->assertSame(['2027-01-15', '2027-01-16', '2027-01-18', '2027-01-22'], $days);
    }

    public function test_the_owner_manages_the_plan_and_nobody_else_sees_it(): void
    {
        $this->subscribe($this->alpha, 'starter');
        $this->signIn($this->alpha);
        $url = $this->at($this->alpha, 'my-business/plan');
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('MyBusiness/Plan')->where('plan.status', 'trial'));
        $this->get($url.'?plan='.$this->plan('business')->id.'&period=year')->assertInertia(fn ($p) => $p->where('choice.when', 'now'));
        $this->post($url, ['plan_id' => $this->plan('business')->id, 'period' => 'month'])->assertSessionHas('success');
        $this->assertSame('business', $this->subs()->for($this->alpha->id)->planVersion->plan->key);
        $this->post($url.'/cancel', ['reason' => 'Trying'])->assertSessionHas('success');
        $this->assertSame('2027-01-14', $this->subs()->for($this->alpha->id)->cancel_on->toDateString());
        $this->post($url.'/keep')->assertSessionHas('success');

        $this->nightsTo('2027-01-08');
        $mine = PlatformInvoice::sole();
        $this->get($url.'/invoices/'.$mine->id)->assertOk();
        $this->signIn($this->beta);
        $this->get($this->at($this->beta, 'my-business/plan/invoices/'.$mine->id))->assertNotFound();
        $this->beta->within(function () {
            $user = User::factory()->create(['status' => 'active', 'password_changed_at' => now()]);
            $user->roles()->attach(\App\Models\Role::where('name', 'Manager')->value('id'));
            $this->manager = $user;
        });
        $this->beta->within(fn () => $this->actingAs($this->manager));
        $this->get($this->at($this->beta, 'my-business/plan'))->assertForbidden();
    }

    private ?User $manager = null;

    public function test_a_closed_shop_opens_only_the_plan_page_for_its_owner(): void
    {
        $sub = $this->subscribe($this->alpha);
        $this->signIn($this->alpha);
        $this->subs()->cancel($sub, 'done');
        $this->nightsTo('2027-01-15');
        $this->assertSame('closed', $sub->fresh()->status);
        $this->get($this->at($this->alpha, 'sales/invoices'))->assertRedirect($this->at($this->alpha, 'my-business/plan'));
        $this->get($this->at($this->alpha, 'my-business/plan'))->assertOk();
    }
}
