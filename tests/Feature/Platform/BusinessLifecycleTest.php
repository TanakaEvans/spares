<?php

namespace Tests\Feature\Platform;

use App\Models\Branch;
use App\Models\Company;
use App\Models\LoginLink;
use App\Models\Part;
use App\Models\Role;
use App\Models\SystemRoute;
use App\Models\User;
use App\Platform\Exceptions\AddressNotAvailableException;
use App\Platform\Models\Business;
use App\Platform\Models\UsageSnapshot;
use App\Platform\Services\BackupVault;
use App\Platform\Services\FileCopies;
use App\Platform\Services\BusinessUpdater;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\SqlLoader;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** Creating, updating, backing up and restoring one business (docs/product/10 §10.7–10.8). */
class BusinessLifecycleTest extends TestCase
{
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        $this->makeShops(false);
    }

    public function test_a_new_shop_starts_blank_and_its_owner_chooses_the_password_once(): void
    {
        $made = app(ProvisionBusiness::class)->create(['name' => 'Kopano Spares', 'slug' => 'Kopano Spares', 'owner_name' => 'Lerato M', 'owner_email' => 'lerato@example.test']);
        $this->assertSame('active', $made['business']->status);
        $made['business']->within(function () {
            $this->assertSame('Kopano Spares', Company::value('name'));
            $this->assertSame(1, Branch::count());
            $this->assertSame(0, Part::count());
            $this->assertSame(['lerato@example.test'], User::pluck('username')->all(), 'no shared admin login');
        });

        $this->get($made['link'])->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Welcome')->where('valid', true)->where('person.name', 'Lerato M'));
        $this->post($made['link'], ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($made['link'], ['password' => 'Good-pass-123', 'password_confirmation' => 'Good-pass-123'])->assertRedirect();
        $this->get($this->at($made['business'], 'dashboard'))->assertOk();
        $this->post($made['link'], ['password' => 'Other-pass-123', 'password_confirmation' => 'Other-pass-123'])->assertSessionHasErrors('password');
        // The link means nothing at another shop.
        $made['business']->within(fn () => LoginLink::query()->update(['used_at' => null]));
        $this->get($this->at($this->beta, parse_url($made['link'], PHP_URL_PATH)))->assertInertia(fn ($p) => $p->where('valid', false));
    }

    public function test_addresses_are_checked(): void
    {
        $service = app(ProvisionBusiness::class);
        foreach (['alpha', 'Alpha!', 'console', 'www', 'ab', ''] as $bad) {
            try {
                $service->address($bad);
                $this->fail("[{$bad}] was accepted");
            } catch (AddressNotAvailableException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('mokwena-spares', $service->address('Mokwena Spares'));
    }

    public function test_a_failed_creation_leaves_nothing_behind(): void
    {
        $files = File::files($this->shopsDir);
        $this->mock(SqlLoader::class)->shouldReceive('load')->andThrow(new \RuntimeException('disk full'));
        try {
            app()->make(ProvisionBusiness::class)->create(['name' => 'Half Shop', 'slug' => 'half-shop', 'owner_name' => 'X', 'owner_email' => 'x@example.test']);
            $this->fail('should have failed');
        } catch (\RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }
        $this->assertFalse(Business::where('slug', 'half-shop')->exists());
        $this->assertCount(count($files), File::files($this->shopsDir));
        $this->assertNull(tenant());
        $this->get('http://half-shop.sparespro.test/')->assertNotFound();
    }

    public function test_restoring_one_shop_leaves_the_other_alone_and_the_second_copy_is_encrypted(): void
    {
        $second = $this->shopsDir.'/second';
        config(['tenancy.backup.second_location' => $second, 'tenancy.backup.key' => base64_encode(random_bytes(32))]);
        $vault = app(BackupVault::class);
        $this->alpha->within(fn () => Part::factory()->create(['part_number' => 'KEEP-1']));
        $file = $vault->backup($this->alpha);
        $copy = $second.'/'.$this->alpha->id.'/'.basename($file).'.enc';
        $this->assertFileExists($copy);
        $this->assertStringNotContainsString('SQLite', file_get_contents('compress.zlib://'.$copy));

        $this->alpha->within(fn () => Part::query()->forceDelete());
        $this->beta->within(fn () => Part::factory()->create(['part_number' => 'BETA-1']));
        sleep(1); // backups are named to the second
        $vault->restore($this->alpha, $copy);

        $this->alpha->within(fn () => $this->assertSame(['KEEP-1'], Part::pluck('part_number')->all()));
        $this->beta->within(fn () => $this->assertSame(['BETA-1'], Part::pluck('part_number')->all()));

        file_put_contents($copy, substr_replace(file_get_contents($copy), 'xxxx', 200, 4));
        $this->expectExceptionMessage('damaged');
        $vault->restore($this->alpha, $copy);
    }

    public function test_photos_go_to_the_second_place_and_come_back(): void
    {
        $second = $this->shopsDir.'/second';
        config(['tenancy.backup.second_location' => $second, 'tenancy.backup.key' => base64_encode(random_bytes(32))]);
        $vault = app(BackupVault::class);
        $here = fn (string $x) => $this->alpha->within(fn () => storage_path("app/private/jobs/{$x}"));
        foreach (['photo.jpg', 'forgotten.jpg'] as $name) {
            File::ensureDirectoryExists(dirname($here($name)));
            file_put_contents($here($name), 'secret picture');
        }
        $file = $vault->backup($this->alpha);
        $away = $second.'/'.$this->alpha->id.'/files/private/jobs/';
        $this->assertStringNotContainsString('secret', file_get_contents($away.'photo.jpg.enc'));
        $stamp = filemtime($away.'photo.jpg.enc');

        // Removed on purpose: kept for some weeks under another name, and it does not come back by itself.
        unlink($here('forgotten.jpg'));
        sleep(1);
        $vault->backup($this->alpha);
        $this->assertCount(1, glob($away.'forgotten.jpg.enc.gone-*'));
        $this->assertSame($stamp, filemtime($away.'photo.jpg.enc')); // copied once

        unlink($here('photo.jpg'));
        file_put_contents($here('new.jpg'), 'newer');
        $this->alpha->within(fn () => app(FileCopies::class)->putBack($second.'/'.$this->alpha->id.'/files'));
        $this->assertSame(['secret picture', 'newer', false], [file_get_contents($here('photo.jpg')), file_get_contents($here('new.jpg')), is_file($here('forgotten.jpg'))]);

        $this->travel(40)->days();
        $this->alpha->within(fn () => app(FileCopies::class)->keep($second.'/'.$this->alpha->id.'/files', 30));
        $this->assertSame([], glob($away.'forgotten.jpg.enc.gone-*'));
        $this->assertFileExists($away.'photo.jpg.enc');
    }

    public function test_a_backup_is_proved_by_restoring_it(): void
    {
        $check = app(BackupVault::class)->check($this->alpha);
        $this->assertTrue($check->passed, (string) $check->message);
    }

    public function test_update_adds_new_permission_keys_but_not_the_ones_the_owner_took_away(): void
    {
        $this->alpha->update(['release' => 'old']);
        $this->alpha->within(function () {
            $cashier = Role::where('name', 'Cashier')->first();
            $cashier->systemRoutes()->detach(SystemRoute::where('name', 'sales.quotes.index')->value('id'));
            SystemRoute::where('name', 'sales.invoices.index')->delete(); // as if this screen came with the new release
        });

        $this->assertSame('updated', app(BusinessUpdater::class)->update($this->alpha)->result);

        $this->assertSame(config('tenancy.release'), $this->alpha->fresh()->release);
        $this->alpha->within(function () {
            $names = Role::where('name', 'Cashier')->first()->systemRoutes()->pluck('name');
            $this->assertContains('sales.invoices.index', $names);
            $this->assertNotContains('sales.quotes.index', $names);
        });
    }

    public function test_a_failed_update_puts_the_shop_back_and_stops_the_wave(): void
    {
        Business::query()->update(['release' => 'old', 'wave' => 1]);
        $this->alpha->within(function () {
            Part::factory()->create(['part_number' => 'KEEP-1']);
            // Make the database change fail for this shop only.
            DB::table('migrations')->where('migration', 'like', '%create_login_links_table')->delete();
        });

        $this->assertSame(1, Artisan::call('businesses:update', ['--wave' => 2]), 'an earlier wave is not finished');
        $this->assertSame(1, Artisan::call('businesses:update', ['--wave' => 1]));

        $this->assertSame('old', $this->alpha->fresh()->release);
        $this->alpha->within(fn () => $this->assertSame(1, Part::count()));
        $this->assertDatabaseHas('releases', ['business_id' => $this->alpha->id, 'result' => 'failed'], 'central');
        $this->assertDatabaseHas('releases', ['result' => 'stopped'], 'central');
    }

    public function test_night_work_backs_up_checks_and_counts(): void
    {
        $this->assertSame(0, Artisan::call('businesses:nightly', ['--all' => true]), Artisan::output());
        $snapshot = UsageSnapshot::where('business_id', $this->alpha->id)->firstOrFail();
        $this->assertSame(1, $snapshot->branches);
        $this->assertSame(1, $snapshot->users);
        $this->assertNotNull($this->alpha->fresh()->last_backup_at);
    }

    public function test_dangerous_commands_need_a_named_business(): void
    {
        $this->assertSame(1, Artisan::call('businesses:run', ['what' => 'migrate:fresh --force']));
        $this->assertGreaterThan(0, $this->alpha->within(fn () => User::count()));
    }
}
