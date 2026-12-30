<?php

namespace Tests;

use App\Models\Company;
use App\Platform\Console\PlatformInstall;
use App\Platform\Models\Business;
use App\Platform\Models\PlatformSetting;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;

abstract class TestCase extends BaseTestCase
{
    /** Every screen is on unless a test is about the switches themselves. */
    protected bool $everythingOn = true;

    /** Switches that change how the work goes, not what is there: a test that is about one switches it on. */
    private const WAYS_OF_WORKING = ['workshop.storeroom_issues', 'workshop.estimates', 'workshop.clocking', 'workshop.checklists', 'workshop.incentives', 'money.shifts'];

    /**
     * The whole suite must pass both ways: as a one-business installation, and
     * (TENANCY_TESTS=1) as one business among many on a shared server.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        // Tests empty the database. With a cached config they would get the real one, so stop before they can.
        $db = $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if ($db !== ':memory:' && ! preg_match('/test(ing)?$/', (string) $db)) {
            throw new \RuntimeException("Tests would empty the database [{$db}]. Run: php artisan config:clear");
        }
        if ($this->everythingOn) {
            config(['features' => collect(config('features'))->map(fn (array $f, string $key) => in_array($key, self::WAYS_OF_WORKING, true) ? ['default' => ['spares' => false, 'both' => false, 'workshop' => false]] + $f : ['default' => ['spares' => true, 'both' => true, 'workshop' => true]] + $f)->all()]);
        }
        // The older tests reckon with 15% VAT: their shops are in South Africa unless they say otherwise.
        Company::creating(fn (Company $c) => $c->country ??= 'South Africa');
        if (getenv('TENANCY_TESTS')) {
            $this->useTenancy(':memory:');
            $business = new Business(['id' => 'btest00001', 'name' => 'Test shop', 'slug' => 'test-shop', 'status' => 'active', 'signing_key' => 'test-key', 'database_server_id' => 1]);
            $business->setInternal('db_name', ':memory:');
            $business->save();
            $business->domains()->create(['domain' => 'localhost']);
            tenancy()->initialize($business);
        }

        return $app;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        set_time_limit(0); // a long job limits its own time; that must not stop the tests that follow
    }

    /** Set a value as whoever may: the shop, or us in the console for what is ours. */
    protected function setSetting(string $key, mixed $value): void
    {
        $settings = app(SettingsService::class);
        if (! $settings->isLocked($key)) {
            $settings->set($key, $value);

            return;
        }
        PlatformSetting::updateOrCreate(['key' => "setting.{$key}"], ['value' => $settings->serialize($value, config('settings_registry')[$key]['type'])]);
        $settings->flush();
    }

    /** Switch this test's application to many-businesses mode with a fresh central database. */
    protected function useTenancy(string $directory): void
    {
        config([
            'tenancy.enabled' => true,
            'tenancy.database.sqlite_directory' => $directory,
            'tenancy.base_domain' => 'sparespro.test',
            'app.url' => 'http://sparespro.test',
            'app.debug' => false, // an error page must not print this test's own code
            'database.connections.central' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
                'synchronous' => 'OFF', 'journal_mode' => 'MEMORY'],
            'database.default' => 'central',
        ]);
        Artisan::call('migrate', ['--database' => 'central', '--force' => true, '--realpath' => true, '--path' => PlatformInstall::paths()]);
        \App\Platform\Models\DatabaseServer::firstOrCreate(['name' => 'main'], ['connection' => 'central']);
    }
}
