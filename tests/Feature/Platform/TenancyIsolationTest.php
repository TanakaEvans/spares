<?php

namespace Tests\Feature\Platform;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Services\CurrencyService;
use App\Services\DocumentStampService;
use App\Services\Portal\PortalAccounts;
use App\Services\SettingsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\TwoShops;
use Tests\TestCase;

/**
 * No shop may ever see or change anything of another (docs/product/10 §10.14).
 * Walks every named route, so a new screen is covered without being listed.
 */
class TenancyIsolationTest extends TestCase
{
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
    }

    /** @return list<array{0:string,1:string,2:string}> name, method, path */
    private function routes(bool $reading): array
    {
        $values = ['entity' => 'customers', 'module' => 'sales', 'path' => 'README.md', 'currency' => '1', 'key' => 'dashboard'];
        $out = [];
        /** @var LaravelRoute $r */
        foreach (Route::getRoutes()->getRoutes() as $r) {
            $name = (string) $r->getName();
            if (in_array('GET', $r->methods(), true) !== $reading || $r->getDomain() || preg_match('/^(login|logout|welcome|debugbar|storage|password|ignition)/', $name)) {
                continue;
            }
            $out[] = [$name, $r->methods()[0], preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $values[$m[1]] ?? '1', $r->uri())];
        }

        return $out;
    }

    public function test_no_screen_of_one_shop_shows_anything_of_another(): void
    {
        $this->withoutVite();
        $this->makeShops();

        foreach ([[$this->alpha, 'ALPHAWORD', 'BETAWORD'], [$this->beta, 'BETAWORD', 'ALPHAWORD']] as [$shop, $own, $foreign]) {
            $this->signIn($shop);
            $leaks = $broken = [];
            $seen = 0;
            foreach ($this->routes(true) as [$name, , $path]) {
                $response = $this->get($this->at($shop, $path));
                $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent()
                    : ($response->baseResponse instanceof BinaryFileResponse ? '' : (string) $response->getContent());
                if (stripos($body, $foreign) !== false) {
                    $leaks[] = $name.' ('.$response->getStatusCode().') …'.substr($body, max(0, stripos($body, $foreign) - 120), 200);
                }
                if ($response->getStatusCode() >= 500) {
                    $broken[] = $name.': '.$response->exception?->getMessage();
                }
                $seen += stripos($body, $own) !== false && substr_count(strtoupper($body), $own) > 1 ? 1 : 0;
            }
            $this->assertSame([], $leaks, "Screens at {$own} that show {$foreign}");
            $this->assertSame([], $broken);
            $this->assertGreaterThan(60, $seen, 'Too few screens showed the shop\'s own data, so this test would not notice a leak.');
        }
    }

    public function test_nothing_done_at_one_shop_changes_another(): void
    {
        $this->makeShops();
        $file = $this->shopsDir.'/'.$this->beta->database()->getName();
        DB::purge('tenant');
        $before = md5_file($file);

        $this->signIn($this->alpha);
        foreach ($this->routes(false) as [, $method, $path]) {
            $this->call($method, $this->at($this->alpha, $path));
        }

        $this->assertSame($before, md5_file($file));
    }

    public function test_a_login_is_worthless_at_another_shop_and_an_unknown_address_opens_nothing(): void
    {
        $this->makeShops(false);
        $this->signIn($this->alpha);
        $this->get($this->at($this->alpha, 'dashboard'))->assertOk();
        $this->get($this->at($this->beta, 'dashboard'))->assertRedirect($this->at($this->beta, 'login'));

        $this->get('http://nobody.sparespro.test/login')->assertNotFound()->assertSee('cannot find that shop');
        $this->get('http://sparespro.test/dashboard')->assertNotFound();
        $this->get('http://sparespro.test/login')->assertNotFound();
        $this->get('http://console.sparespro.test/sales/pos')->assertNotFound();
        $this->assertNull(tenant());
        $this->assertSame('central', DB::getDefaultConnection());
    }

    /** Somebody of a customer (docs/modules/02-sales-pos/2.15): their login is of one shop, and shows that shop only. */
    public function test_a_portal_login_of_one_shop_is_nobody_at_the_other(): void
    {
        $this->withoutVite();
        $this->makeShops();
        foreach ([$this->alpha, $this->beta] as $shop) {
            $shop->within(function () {
                app(SettingsService::class)->set('feature.sales.portal', true);
                $customer = Customer::where('is_walk_in', false)->firstOrFail();
                [$person] = app(PortalAccounts::class)->invite($customer->fresh(), 'Sipho', 'sipho@garage.test', Branch::value('id'), User::firstOrFail());
                app(PortalAccounts::class)->choosePassword($person, 'Garage-2026');
            });
        }
        $this->post($this->at($this->alpha, 'portal/login'), ['login' => 'sipho@garage.test', 'password' => 'Garage-2026'])->assertRedirect($this->at($this->alpha, 'portal'));
        foreach (['portal', 'portal/find?q=pads', 'portal/orders', 'portal/account', 'portal/basket'] as $page) {
            $body = (string) $this->get($this->at($this->alpha, $page))->assertOk()->getContent();
            $this->assertStringContainsString('ALPHAWORD', $body, $page);
            $this->assertStringNotContainsString('BETAWORD', $body, $page);
        }
        $this->get($this->at($this->beta, 'portal/account'))->assertRedirect($this->at($this->beta, 'portal/login'));
        $this->get('http://sparespro.test/portal/login')->assertNotFound();
    }

    public function test_settings_currency_and_cache_follow_the_shop_even_in_one_long_running_object(): void
    {
        $this->makeShops(false);
        $settings = new SettingsService;
        $currency = new CurrencyService;
        $this->alpha->within(function () use ($settings, $currency) {
            $settings->set('sales.default_markup_pct', 11);
            Cache::put('x', 'alpha');
            DB::table('currencies')->where('is_base', true)->update(['symbol' => 'AAA']);
            $this->assertSame('AAA', $currency->base()->symbol);
        });
        $this->beta->within(function () use ($settings, $currency) {
            $this->assertEquals(40, $settings->get('sales.default_markup_pct'));
            $this->assertNull(Cache::get('x'));
            $this->assertSame('R', $currency->base()->symbol);
        });
        $this->alpha->within(fn () => $this->assertEquals(11, $settings->get('sales.default_markup_pct')));
    }

    public function test_one_worker_serves_two_shops_in_turn(): void
    {
        $this->makeShops(false);
        foreach ([$this->alpha, $this->beta] as $shop) {
            $shop->within(fn () => app(SettingsService::class)->set('comms.email_from_name', $shop->name));
        }
        config(['queue.default' => 'database', 'queue.connections.database.connection' => 'central', 'cache.default' => 'database']);
        ShopJob::$seen = [];
        foreach ([1, 2] as $_) {
            foreach ([$this->alpha, $this->beta] as $shop) {
                $shop->within(function () use ($shop) {
                    ShopJob::dispatch($shop->id); // sent when this line ends, so not from an arrow function
                });
            }
        }
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 1024]); // a long test run holds more than the usual 128 MB

        $a = [$this->alpha->id, 'AlphaWORD Spares', 'AlphaWORD Spares'];
        $b = [$this->beta->id, 'BetaWORD Spares', 'BetaWORD Spares'];
        $this->assertSame([$a, $b, $a, $b], ShopJob::$seen);
        $this->assertNull(tenant());
    }

    public function test_document_codes_belong_to_one_shop_and_survive_a_new_web_address(): void
    {
        $this->makeShops(false);
        $url = $this->alpha->within(fn () => app(DocumentStampService::class)->build('invoice', 'INV-1', ['Total' => '100.00'])['verify_url']);
        $this->assertStringContainsString("sparespro.test/verify/{$this->alpha->id}/document", $url);

        $this->get($url)->assertOk()->assertSee('Authentic document');
        $this->get(str_replace($this->alpha->id, $this->beta->id, $url))->assertOk()->assertDontSee('Authentic document');
        // The old kind of link, straight at a shop.
        $query = '?'.parse_url($url, PHP_URL_QUERY);
        $this->get($this->at($this->beta, 'verify/document').$query)->assertDontSee('Authentic document');
        $this->get($this->at($this->alpha, 'verify/document').$query)->assertSee('Authentic document');
    }

    public function test_server_screens_are_not_for_shops(): void
    {
        $this->makeShops(false);
        $this->signIn($this->alpha);
        $this->get($this->at($this->alpha, 'admin/backups'))->assertNotFound();
        $this->get($this->at($this->alpha, 'admin/health'))->assertOk()->assertDontSee('storage/logs')->assertDontSee('Scheduler');
    }
}

class ShopJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** @var list<array<int, ?string>> */
    public static array $seen = [];

    public function __construct(public string $expected) {}

    public function handle(SettingsService $settings): void
    {
        self::$seen[] = [tenant()?->getTenantKey(), Company::first()->name, $settings->get('comms.email_from_name')];
    }
}
