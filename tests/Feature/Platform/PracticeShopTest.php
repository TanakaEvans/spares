<?php

namespace Tests\Feature\Platform;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Business;
use App\Platform\Services\PracticeService;
use App\Platform\Services\ProvisionBusiness;
use App\Providers\AppServiceProvider;
use App\Services\Health\HealthCheckRunner;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\TwoShops;
use Tests\TestCase;

class PracticeShopTest extends TestCase
{
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        $this->makeShops(false);
        $this->withoutVite();
    }

    private function door(bool $fresh = false): string
    {
        return $this->post($this->at($this->alpha, 'help/practice'), ['fresh' => $fresh])->assertRedirect()->headers->get('Location');
    }

    public function test_one_press_opens_a_practice_shop_that_cannot_touch_the_real_one(): void
    {
        $this->signIn($this->alpha);
        $door = $this->door();
        $practice = Business::where('practice_of', $this->alpha->id)->sole();
        $this->assertStringContainsString('alpha-practice', $door);
        $this->assertSame([], $practice->within(fn () => AuditLog::whereNotNull('user_id')->pluck('action')->all()), 'the owner of Alpha is nobody there');
        $this->assertGreaterThan(0, $practice->within(fn () => AuditLog::count()));
        $this->get($door)->assertRedirect();
        $this->get($this->at($practice, 'dashboard'))->assertOk()->assertInertia(fn ($p) => $p->has('platform.practice.tasks', 3)->where('platform.practice.tasks.0.done', false)->where('platform.practice.home', $this->alpha->url('/dashboard')));

        [$part, $walkIn] = $practice->within(fn () => [Part::where('part_number', 'PR-1001')->value('id'), Customer::walkIn()->id]);
        $this->post($this->at($practice, 'sales/pos'), ['customer_id' => $walkIn, 'lines' => [['part_id' => $part, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 289.80]]])->assertSessionHas('pos_sale');
        $this->get($this->at($practice, 'dashboard'))->assertInertia(fn ($p) => $p->where('platform.practice.tasks.0.done', true));

        $this->assertSame([1, 0, 0], [$practice->within(fn () => SalesDocument::count()), $this->alpha->within(fn () => SalesDocument::count()), $this->alpha->within(fn () => Part::count())]);
        $this->assertSame([], $practice->within(fn () => collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->pluck('label')->all()));
        $this->assertSame(['array', false], [$practice->within(fn () => config('mail.default')), $practice->within(fn () => User::where('username', $this->alpha->contact_email)->sole()->is_support ? true : false)]);
    }

    public function test_the_door_opens_once_and_only_at_the_practice_shop(): void
    {
        $this->signIn($this->alpha);
        $door = $this->door();
        $this->get(str_replace('alpha-practice', 'beta', $door))->assertNotFound();
        $this->get($door)->assertRedirect();
        $this->get($door)->assertNotFound();
        $this->expectException(RefusedException::class);
        $practice = Business::where('practice_of', $this->alpha->id)->sole();
        app(PracticeService::class)->open($practice, $practice->within(fn () => User::firstOrFail()));
    }

    public function test_starting_again_makes_a_fresh_one_and_it_goes_with_its_shop(): void
    {
        $this->signIn($this->alpha);
        $this->door();
        $first = Business::where('practice_of', $this->alpha->id)->value('id');
        $this->door(true);
        $this->assertNotSame($first, Business::where('practice_of', $this->alpha->id)->sole()->id);
        Artisan::call('businesses:nightly', ['--all' => true]);
        $this->assertNull(Business::where('practice_of', $this->alpha->id)->sole()->last_backup_at);
        app(ProvisionBusiness::class)->erase($this->alpha->fresh());
        $this->assertSame([$this->beta->id], Business::pluck('id')->all());
    }

    public function test_a_practice_shop_nobody_opens_is_removed_and_real_shops_never(): void
    {
        $this->signIn($this->alpha);
        $this->get($this->door())->assertRedirect();
        $practice = Business::where('practice_of', $this->alpha->id)->sole();
        $this->assertNotNull($practice->practised_at);
        $this->travel(59)->days();
        $this->assertSame(0, app(PracticeService::class)->removeUnused());
        $this->travel(2)->days();
        $this->assertSame(1, app(PracticeService::class)->removeUnused());
        $this->assertEqualsCanonicalizing([$this->alpha->id, $this->beta->id], Business::pluck('id')->all());
    }

    public function test_the_debug_bar_is_never_on_where_many_shops_live(): void
    {
        config(['debugbar.enabled' => true]);
        (new AppServiceProvider($this->app))->register();
        $this->assertFalse(config('debugbar.enabled'));
    }

    public function test_a_shop_is_shut_while_it_is_updated(): void
    {
        $this->alpha->shut();
        $this->get($this->at($this->alpha, 'login'))->assertStatus(503)->assertSee('Back in a minute');
        $this->get($this->at($this->beta, 'login'))->assertOk();
        $this->alpha->openAgain();
        $this->get($this->at($this->alpha, 'login'))->assertOk();
    }
}
