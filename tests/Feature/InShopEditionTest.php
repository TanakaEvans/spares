<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Services\BackupService;
use App\Services\LicenceService;
use App\Services\ShopPackage;
use App\Support\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** SparesPro on the shop's own PC: licence, safe update, and moving the whole shop. */
class InShopEditionTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice {
        SetsUpAnOffice::setUp as private office;
    }

    private string $private;

    private string $dir;

    protected function setUp(): void
    {
        $this->office();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Only for a shop on its own PC.');
        }
        $this->dir = sys_get_temp_dir().'/sp-inshop-'.getmypid();
        File::ensureDirectoryExists($this->dir.'/app');
        $this->app->useStoragePath($this->dir);
        $pair = sodium_crypto_sign_keypair();
        $this->private = base64_encode(sodium_crypto_sign_secretkey($pair));
        config(['setup.licence_key' => base64_encode(sodium_crypto_sign_publickey($pair))]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (isset($this->dir)) {
            File::deleteDirectory($this->dir);
        }
    }

    private function licence(string $until, array $more = []): string
    {
        return LicenceService::sign($more + ['business' => 'North Spares', 'plan' => 'Shop', 'until' => $until], $this->private);
    }

    private function load(string $contents)
    {
        return $this->actingAs($this->owner)->post(route('my-business.licence.store'), ['file' => UploadedFile::fake()->createWithContent('licence.json', $contents)]);
    }

    private function sale(): array
    {
        return ['customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115]]];
    }

    public function test_an_ended_licence_stops_new_work_but_never_a_sale_or_reading(): void
    {
        $rule = fn () => $this->actingAs($this->owner)->put(route('my-business.rules.update'), []);
        $this->load($this->licence(today()->addYear()->toDateString()))->assertSessionHasNoErrors();
        $this->load($this->licence(today()->subDays(3)->toDateString(), ['made' => today()->addDay()->toDateString()]))->assertSessionHasNoErrors();
        $this->assertSame('late', app(LicenceService::class)->state()['status']);
        $this->assertStringNotContainsString('licence has ended', (string) $rule()->getSession()->get('error'));

        $this->travel(12)->days();
        $rule()->assertSessionHas('error', fn ($m) => str_contains($m, 'licence has ended'));
        $this->post(route('sales.pos.store'), $this->sale())->assertSessionHas('pos_sale');
        $this->get(route('sales.invoices.index'))->assertOk();
        $this->load($this->licence(today()->addYear()->toDateString(), ['made' => today()->toDateString()]))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('licence has ended', (string) $rule()->getSession()->get('error'));
    }

    public function test_a_changed_or_older_licence_is_refused_and_a_lost_one_locks_nobody_out(): void
    {
        $this->assertSame('active', app(LicenceService::class)->state()['status']);
        $good = json_decode($this->licence('2099-01-01'), true);
        $changed = ['licence' => base64_encode(str_replace('2099', '2199', base64_decode($good['licence'])))] + $good;
        foreach ([json_encode($changed), 'rubbish', '{}'] as $bad) {
            $this->load($bad)->assertSessionHasErrors('file');
        }
        $this->load(json_encode($good))->assertSessionHasNoErrors();
        $this->load($this->licence('2098-01-01', ['made' => '2020-01-01']))->assertSessionHasErrors('file');
        $this->actingAs($this->person('Manager'))->get(route('my-business.licence'))->assertForbidden();
    }

    public function test_without_a_licence_key_nothing_is_asked(): void
    {
        config(['setup.licence_key' => null]);
        $this->assertNull(app(LicenceService::class)->state());
        $this->actingAs($this->owner)->get(route('my-business.licence'))->assertNotFound();
    }

    /** Work in a real file: the test database lives in memory and cannot be put back. */
    private function onDisk(callable $work): void
    {
        $file = $this->dir.'/shop.sqlite';
        DB::statement('VACUUM INTO ?', [$file]);
        config(['database.connections.disk' => ['database' => $file] + config('database.connections.sqlite'), 'database.default' => 'disk']);
        try {
            $work();
        } finally {
            DB::purge('disk');
            config(['database.default' => 'sqlite']);
        }
    }

    public function test_a_failed_update_puts_the_data_back_and_opens_the_shop_again(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::commit(); // VACUUM cannot run inside a transaction
        }
        $this->onDisk(function () {
            $parts = Part::count();
            $bad = $this->dir.'/migrations';
            File::ensureDirectoryExists($bad);
            File::put($bad.'/2099_01_01_000000_broken.php', "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nreturn new class extends Migration { public \$withinTransaction = false; public function up(): void { \\DB::table('parts')->update(['description' => 'spoiled']); throw new RuntimeException('broken on purpose'); } };");
            app('migrator')->path($bad);

            $this->assertSame(1, Artisan::call('app:update'));
            $this->assertSame([$parts, 0], [Part::count(), Part::where('description', 'spoiled')->count()]);
            $this->assertFalse(app()->isDownForMaintenance());
        });
    }

    public function test_a_whole_shop_moves_in_one_locked_file_and_every_figure_is_the_same(): void
    {
        $this->actingAs($this->owner)->post(route('sales.pos.store'), $this->sale());
        File::ensureDirectoryExists($this->dir.'/app/public/brand');
        File::put($this->dir.'/app/public/brand/logo.png', 'logo');
        if (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $this->onDisk(function () {
            $package = app(ShopPackage::class);
            $package->make($this->dir.'/shop.zip', 'long-enough-1');
            $this->assertStringNotContainsString('North', File::get($this->dir.'/shop.zip'));
            try {
                $package->open($this->dir.'/shop.zip', 'wrong-password');
                $this->fail('opened with a wrong password');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Wrong password', $e->getMessage());
            }

            $open = $package->open($this->dir.'/shop.zip', 'long-enough-1');
            SalesDocument::query()->update(['total_incl' => 1]);
            DB::table('gl_journal_lines')->update(['debit' => 0]);
            $this->assertNotSame([], $package->different($open['about']));
            app(BackupService::class)->putBack($open['dir'].'/database.sql');
            $this->assertSame([], $package->different($open['about']));
            File::delete($this->dir.'/app/public/brand/logo.png');
            $package->placeFiles($open['dir']);
            $this->assertSame('logo', File::get($this->dir.'/app/public/brand/logo.png'));
            File::deleteDirectory($open['dir']);
        });
    }

    public function test_a_shop_with_work_in_it_is_never_overwritten_by_a_package(): void
    {
        $this->assertSame(1, Artisan::call('app:unpack', ['file' => 'x.zip']));
        $this->assertStringContainsString('work in this shop already', Artisan::output());
    }

    public function test_an_error_shows_a_code_that_is_in_the_log(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/offline-test-crash', fn () => throw new \LogicException('secret detail'))->name('help.crash');
        config(['logging.default' => 'here', 'logging.channels.here' => ['driver' => 'single', 'path' => $this->dir.'/logs/laravel.log']]);
        $page = $this->actingAs($this->owner)->get('/offline-test-crash')->assertStatus(500)->assertDontSee('secret detail');
        preg_match('/[A-Z0-9]{3}-[A-Z0-9]{3}/', $page->getContent(), $m);
        $this->assertSame(ErrorCode::current(), $m[0]);
        $this->assertStringContainsString($m[0], File::get($this->dir.'/logs/laravel.log'));
    }
}
