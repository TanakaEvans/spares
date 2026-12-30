<?php

namespace Tests\Feature\Platform;

use App\Models\ApiKey;
use App\Models\Customer;
use App\Models\Part;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Business;
use App\Platform\Models\DatabaseServer;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\ServiceDay;
use App\Platform\Services\Addresses;
use App\Platform\Services\AgreedService;
use App\Platform\Services\MoveBusiness;
use App\Platform\Services\SqlLoader;
use App\Platform\Services\TestCopy;
use App\Services\ReadCopy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ConsoleLogin;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** Phase 18.8 and 18.9: watching, and what a large customer may ask for (docs/operations/large-setup.md). */
class LargeCustomerTest extends TestCase
{
    use ConsoleLogin, TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        Mail::fake();
        $this->makeShops(false);
    }

    private function secondServer(int $most = 1): DatabaseServer
    {
        File::ensureDirectoryExists($this->shopsDir.'/big');
        config(['database.connections.big' => ['directory' => $this->shopsDir.'/big', 'is_server' => true] + config('database.connections.central')]);

        return DatabaseServer::create(['name' => 'big', 'connection' => 'big', 'max_businesses' => $most, 'accepts_new' => false]);
    }

    public function test_a_business_moves_to_its_own_server_and_the_old_database_stays_a_week(): void
    {
        $big = $this->secondServer();
        $this->alpha->within(fn () => $this->fill('ALPHAWORD'));
        $name = $this->alpha->database()->getName();

        $this->artisan("businesses:move {$this->alpha->slug} big --yes")->assertSuccessful();
        $shop = $this->alpha->fresh();
        $this->assertSame([$big->id, null], [$shop->database_server_id, $shop->shut_until]);
        $this->assertFileExists("{$this->shopsDir}/big/{$name}");
        $this->assertSame('PN-ALPHAWORD', $shop->within(fn () => Part::value('part_number')));
        // New work goes to the new one only.
        $old = md5_file("{$this->shopsDir}/{$name}");
        $shop->within(fn () => Customer::query()->update(['phone' => '011']));
        $this->assertSame($old, md5_file("{$this->shopsDir}/{$name}"));
        $this->signIn($shop);
        $this->get($this->at($shop, 'dashboard'))->assertOk();

        $this->artisan("businesses:move {$shop->slug} main --yes")->assertFailed(); // first finish the last one
        $this->artisan("businesses:move {$shop->slug} --finish --yes")->expectsOutputToContain('kept until '.now()->addDays(7)->toDateString().'. Nothing was removed.')->assertFailed();
        $this->artisan("businesses:move {$this->beta->slug} big --yes")->assertFailed(); // full
        $this->travel(MoveBusiness::KEEP_DAYS + 1)->days();
        $this->artisan("businesses:move {$shop->slug} --finish --yes")->assertSuccessful();
        $this->assertFileDoesNotExist("{$this->shopsDir}/{$name}");
        $this->assertFileExists("{$this->shopsDir}/big/{$name}");
        $this->assertNull($shop->fresh()->moved_from);
    }

    public function test_a_move_that_goes_wrong_leaves_the_business_where_it_was(): void
    {
        $big = $this->secondServer();
        $name = $this->alpha->database()->getName();
        $this->partialMock(SqlLoader::class, fn ($m) => $m->shouldReceive('load')->andReturnUsing(function ($db, $file) {
            copy($file, $db->getDatabaseName());
            $db->table('settings')->insert(['key' => 'lost.on.the.way', 'value' => '1']); // the copy is not equal

            return 1;
        }));
        try {
            app(MoveBusiness::class)->move($this->alpha->fresh(), $big);
            $this->fail('It should have stopped.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('settings', $e->getMessage());
        }
        $shop = $this->alpha->fresh();
        $this->assertSame([DatabaseServer::where('name', 'main')->value('id'), null, null], [$shop->database_server_id, $shop->moved_from, $shop->shut_until]);
        $this->assertFileDoesNotExist("{$this->shopsDir}/big/{$name}");
        $this->assertSame(1, $shop->within(fn () => User::count()));

        file_put_contents("{$this->shopsDir}/big/{$name}", 'somebody else’s');
        $this->expectException(RefusedException::class);
        try {
            app(MoveBusiness::class)->move($shop, $big);
        } finally {
            $this->assertSame('somebody else’s', file_get_contents("{$this->shopsDir}/big/{$name}")); // never touched
        }
    }

    public function test_a_shop_at_its_own_web_address(): void
    {
        $this->partialMock(Addresses::class, fn ($m) => $m->shouldAllowMockingProtectedMethods()->shouldReceive('ips')->andReturnUsing(fn ($h) => $h === 'elsewhere.co.za' ? ['9.9.9.9'] : ['1.2.3.4']));
        $owner = $this->staff();
        $add = fn (string $d) => $this->asStaff($owner)->post($this->console("businesses/{$this->alpha->id}/address"), ['domain' => $d, 'reason' => 'Asked']);
        foreach (['elsewhere.co.za', 'https://shop.co.za', 'x.sparespro.test', 'shop'] as $bad) {
            $add($bad)->assertSessionHas('error');
        }
        $add('Shop.Alpha.co.za')->assertSessionHas('success');
        $this->asStaff($owner)->post($this->console("businesses/{$this->beta->id}/address"), ['domain' => 'shop.alpha.co.za', 'reason' => 'x'])->assertSessionHas('error');
        $this->get('http://shop.alpha.co.za/login')->assertOk();
        $this->assertStringContainsString('alpha.sparespro.test', $this->alpha->fresh()->url());
        foreach (['shop.alpha.co.za' => 200, 'alpha.sparespro.test' => 200, 'console.sparespro.test' => 200, 'other.co.za' => 404] as $d => $status) {
            $this->get($this->site("certificate-ok?domain={$d}"))->assertStatus($status);
        }
        $id = $this->alpha->domains()->where('domain', 'shop.alpha.co.za')->value('id');
        $change = fn (Business $b, int $id, string $what) => $this->asStaff($owner)->post($this->console("businesses/{$b->id}/address-change"), ['id' => $id, 'what' => $what, 'reason' => 'x']);
        $change($this->beta, $id, 'main')->assertNotFound();
        $change($this->alpha, $id, 'main')->assertSessionHas('success');
        $this->assertStringContainsString('shop.alpha.co.za', $this->alpha->fresh()->url());
        $this->get('http://alpha.sparespro.test/login')->assertOk(); // the old one stays
        $change($this->alpha, $this->alpha->domains()->where('domain', 'alpha.sparespro.test')->value('id'), 'remove')->assertSessionHas('error');
        $change($this->alpha, $id, 'remove')->assertSessionHas('success');
        $this->assertStringContainsString('alpha.sparespro.test', $this->alpha->fresh()->url());
        $this->get('http://shop.alpha.co.za/login')->assertNotFound();
    }

    public function test_a_test_copy_has_the_shops_data_and_reaches_nobody(): void
    {
        $this->alpha->within(function () {
            $this->fill('ALPHAWORD');
            ApiKey::create(['name' => 'Webshop', 'starts_with' => 'sp_x', 'hash' => str_repeat('a', 64), 'scopes' => ['stock.read'], 'user_id' => User::value('id')]);
        });
        $this->asStaff($this->staff())->post($this->console("businesses/{$this->alpha->id}/test-copy"), ['reason' => 'Asked'])->assertSessionHas('success');
        $copy = app(TestCopy::class)->of($this->alpha);
        $this->assertSame(['active', 1, 'alpha-test'], [$copy->status, $copy->wave, $copy->slug]);
        $this->assertNotSame($this->alpha->signing_key, $copy->signing_key);
        $copy->within(function () {
            $this->assertSame('PN-ALPHAWORD', Part::value('part_number'));
            $this->assertSame(0, ApiKey::count());
            $this->assertSame('array', config('mail.default'));
            Part::query()->update(['description' => 'Changed in the copy']);
        });
        $this->assertSame('Brake pads ALPHAWORD', $this->alpha->within(fn () => Part::value('description')));
        $this->assertSame(1, $this->alpha->within(fn () => ApiKey::count()));

        // The same sign-in as in the shop, and it says on every page what this is.
        $this->signIn($this->alpha);
        $this->get($this->at($copy, 'dashboard'))->assertRedirect(); // not signed in there by itself
        $copy->within(fn () => User::query()->update(['password' => bcrypt('Correct-horse-1'), 'password_changed_at' => now()]));
        $this->post($this->at($copy, 'login'), ['login' => $this->alpha->contact_email, 'password' => 'Correct-horse-1'])->assertRedirect();
        $this->get($this->at($copy, 'dashboard'))->assertOk()->assertInertia(fn ($p) => $p->where('platform.practice.tasks', [])->whereNot('platform.practice.copied_at', null));

        // A practice shop is something else; neither takes the place of the other.
        $this->assertNull(Business::where('practice_of', $this->alpha->id)->where('is_copy', false)->first());
        $this->asStaff($this->staff())->post($this->console("businesses/{$this->alpha->id}/test-copy"), ['reason' => 'Again'])->assertSessionHas('success');
        $this->assertSame(1, Business::where('practice_of', $this->alpha->id)->count());
        $this->assertSame('Brake pads ALPHAWORD', app(TestCopy::class)->of($this->alpha)->within(fn () => Part::value('description')));
        $this->asStaff($this->staff())->post($this->console("businesses/{$this->alpha->id}/test-copy"), ['reason' => 'Done', 'remove' => true]);
        $this->assertNull(app(TestCopy::class)->of($this->alpha));
    }

    public function test_an_update_waits_for_the_time_the_customer_chose(): void
    {
        $this->alpha->update(['update_day' => 7, 'update_hour' => 23, 'wave' => 3]);
        $this->beta->update(['wave' => 1]);
        config(['tenancy.release' => '99.1']);
        $release = fn (Business $b) => $b->fresh()->release;
        $this->travelTo('2027-01-10 23:30:00'); // a Sunday
        $this->artisan('businesses:update --due')->assertSuccessful();
        $this->assertNotSame('99.1', $release($this->alpha), 'the volunteers go first');
        $this->artisan('businesses:update --wave=1')->assertSuccessful();
        $this->artisan('businesses:update --wave=3')->expectsOutputToContain('at its own time, Sunday 23:00')->assertSuccessful();
        $this->assertNotSame('99.1', $release($this->alpha));
        $this->travelTo('2027-01-11 23:30:00'); // Monday
        $this->artisan('businesses:update --due');
        $this->travelTo('2027-01-10 22:59:00');
        $this->artisan('businesses:update --due');
        $this->assertNotSame('99.1', $release($this->alpha));
        $this->travelTo('2027-01-11 00:30:00'); // still the Sunday night
        $this->artisan('businesses:update --due')->assertSuccessful();
        $this->assertSame('99.1', $release($this->alpha));
    }

    public function test_agreed_service_is_watched_told_and_reported_with_the_minutes_nobody_looked(): void
    {
        $this->travelTo('2027-02-01 00:00:00');
        $this->asStaff($this->staff('support'))->post($this->console("businesses/{$this->alpha->id}/service"), ['service_percent' => 99.5, 'reason' => 'x'])->assertForbidden();
        $this->asStaff($this->staff())->post($this->console("businesses/{$this->alpha->id}/service"), ['service_percent' => 99.5, 'service_answer_hours' => 8, 'reason' => 'Contract'])->assertSessionHas('success');
        tenancy()->end();
        config(['ops.alert_url' => 'https://chat.example.com/hook']);
        $service = app(AgreedService::class);
        $say = function (int $status) use ($service) {
            Http::swap(new Factory);
            Http::fake(['chat.example.com/*' => Http::response(''), '*' => Http::response($status === 200 ? 'ok' : 'x', $status)]);
            $service->watch();
            $this->travel(1)->minutes();

            return Http::recorded(fn ($r) => str_contains($r->url(), 'chat.example.com'))->map(fn ($p) => $p[0]['text'])->values()->all();
        };
        foreach (range(1, 5) as $i) {
            $this->assertSame([], $say(200));
        }
        $this->assertSame([], $say(500));
        $this->assertStringContainsString('does not answer', $say(500)[0]);
        $this->assertSame([], $say(500)); // told once
        $this->assertStringContainsString('answers again', $say(200)[0]);
        $this->alpha->fresh()->update(['shut_until' => now()->addMinutes(5)]);
        $this->assertSame([], $say(503));
        $this->alpha->fresh()->update(['shut_until' => null]);
        $day = ServiceDay::firstOrFail();
        $this->assertSame([10, 3, 1, 3], [$day->watched, $day->down, $day->planned, count($day->faults)]);
        $this->assertSame(1, ServiceDay::count()); // the other shop agreed nothing

        $this->travelTo('2027-02-01 00:20:00');
        HelpRequest::create(['business_id' => $this->alpha->id, 'person' => 'A', 'message' => 'Late', 'answered_at' => now()->addHours(9)]);
        HelpRequest::create(['business_id' => $this->alpha->id, 'person' => 'A', 'message' => 'In time', 'answered_at' => now()->addHours(7)]);
        $r = $service->month($this->alpha->fresh(), CarbonImmutable::parse('2027-02-01'));
        // 20 minutes, 1 planned: 19 count. 3 down and 10 nobody looked.
        $this->assertSame([20, 3, 10, 1, 31.57, false, 2, 1], [$r['minutes'], $r['down'], $r['unseen'], $r['planned'], $r['percent'], $r['kept'], $r['asked'], $r['late']]);
        $this->asStaff($this->staff('support'))->get($this->console("businesses/{$this->alpha->id}/service-report"))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->asStaff($this->staff())->get($this->console("businesses/{$this->beta->id}/service-report"))->assertNotFound();
        tenancy()->end();
        $this->travelTo('2027-03-01 07:00:00');
        $this->assertSame(0, Artisan::call('platform:watch', ['--report' => true]));
        $this->assertSame('AlphaWORD Spares', trim(Artisan::output()));
    }

    public function test_a_watching_program_gets_an_answer_only_with_the_key(): void
    {
        $this->get($this->at($this->alpha, 'up/shop'))->assertOk()->assertSee('ok');
        $this->get($this->site('up/shop'))->assertNotFound();
        $this->get($this->site('up/deep?key='))->assertNotFound();
        config(['ops.monitor_key' => 'long-key']);
        $this->get($this->site('up/deep?key=wrong'))->assertNotFound();
        $this->get($this->at($this->alpha, 'up/deep?key=long-key'))->assertNotFound(); // not at a shop
        tenancy()->end();
        Cache::put('scheduler.heartbeat', now()->toIso8601String());
        $this->get($this->site('up/deep?key=long-key'))->assertOk()->assertJsonPath('checks.database.ok', true)->assertDontSee('ALPHAWORD');
        $this->travel(31)->hours();
        $this->withToken('long-key')->get($this->site('up/deep'))->assertStatus(503)->assertJsonPath('checks.scheduler.ok', false)->assertJsonPath('checks.backups.say', '2 late');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => 1]);
        $this->withToken('long-key')->get($this->site('up/deep'))->assertJsonPath('checks.queue.ok', false);
    }

    public function test_without_a_reading_copy_reports_read_as_always(): void
    {
        $this->signIn($this->alpha);
        $this->get($this->at($this->alpha, 'reports/dashboard'))->assertHeaderMissing('X-Read-From');
        $this->assertFalse($this->alpha->within(fn () => app(ReadCopy::class)->use()));
        $this->artisan('read-copy:beat')->assertSuccessful();
        $this->assertSame(0, $this->alpha->within(fn () => DB::table('read_copy_beats')->count()));
    }
}
