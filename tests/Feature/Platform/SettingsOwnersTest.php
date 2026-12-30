<?php

namespace Tests\Feature\Platform;

use App\Exceptions\SettingLockedException;
use App\Models\User;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformSetting;
use App\Services\SettingsService;
use Tests\Support\ConsoleLogin;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** What is ours, what is the shop's, and our limits (docs/product/14 §14.3). */
class SettingsOwnersTest extends TestCase
{
    use ConsoleLogin;
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        $this->makeShops(false);
    }

    private function at($shop, string $key): mixed
    {
        return $shop->within(fn () => app(SettingsService::class)->get($key));
    }

    public function test_our_setting_reaches_every_shop_and_no_shop_can_change_it(): void
    {
        $this->asStaff($this->staff());
        $this->post($this->console('rules'), ['server' => ['setting.backup.retention_days' => 45], 'reason' => 'More room'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(45, $this->at($this->alpha, 'backup.retention_days'));
        $this->assertSame(45, $this->at($this->beta, 'backup.retention_days'));
        $this->assertSame('More room', PlatformAuditLog::where('event', 'rules.changed')->sole()->reason);

        $this->alpha->within(function () {
            $settings = app(SettingsService::class);
            $this->assertTrue($settings->isLocked('backup.retention_days'));
            try {
                $settings->set('backup.retention_days', 1);
                $this->fail('A shop changed what is ours.');
            } catch (SettingLockedException $e) {
                $this->assertStringContainsString('SparesPro', $e->userMessage());
            }
        });
        // Also not by sending the request by hand.
        $this->app['auth']->shouldUse('web');
        tenancy()->initialize($this->alpha);
        $owner = User::firstOrFail();
        $owner->forceFill(['password_changed_at' => now(), 'password_expires_at' => null])->save();
        $r = $this->actingAs($owner, 'web')->put(rtrim($this->alpha->url(), '/').route('admin.settings.update', [], false), ['values' => ['backup.retention_days' => 1]]);
        $r->assertSessionHasErrors('values.backup.retention_days');
        $this->assertSame(45, $this->at($this->alpha, 'backup.retention_days'));
    }

    public function test_a_shop_may_be_stricter_than_our_limit_but_never_looser(): void
    {
        $this->alpha->within(fn () => app(SettingsService::class)->set('security.password_expiry_days', 200));
        PlatformSetting::create(['key' => 'limit.security.password_min_length', 'value' => '10']);
        PlatformSetting::create(['key' => 'limit.security.password_expiry_days', 'value' => '120']);

        app(SettingsService::class)->flush(); // as after the minute that shops keep our values
        $this->assertSame(10, $this->at($this->beta, 'security.password_min_length'));
        $this->assertSame(120, $this->at($this->alpha, 'security.password_expiry_days'), 'chosen before we set the limit');
        $this->beta->within(function () {
            $settings = app(SettingsService::class);
            $settings->set('security.password_min_length', 12);
            $this->assertSame(['value' => 12, 'source' => 'business'], $settings->resolve('security.password_min_length'));
            foreach ([['security.password_min_length', 8], ['security.password_expiry_days', 121], ['security.password_expiry_days', 0]] as [$key, $value]) {
                try {
                    $settings->set($key, $value);
                    $this->fail("{$key} = {$value} went past our limit.");
                } catch (SettingLockedException) {
                }
            }
        });
    }

    public function test_the_console_checks_values_and_shows_where_each_comes_from(): void
    {
        $this->alpha->within(fn () => app(SettingsService::class)->set('sales.quote_expiry_days', 9));
        $this->asStaff($this->staff());
        $this->post($this->console('rules'), ['server' => ['setting.backup.retention_days' => 'soon'], 'reason' => 'x'])->assertSessionHasErrors();
        $this->get($this->console('rules'))->assertOk()->assertInertia(fn ($p) => $p->has('server', count(config('settings_owners.platform')) + count(config('settings_owners.limits'))));
        $this->get($this->console("businesses/{$this->alpha->id}/settings"))->assertOk()->assertInertia(function ($p) {
            $row = collect($p->toArray()['props']['settings'])->firstWhere('key', 'sales.quote_expiry_days');
            $this->assertSame(['9', 'business'], [$row['value'], $row['source']]);
        });
        $this->asStaff($this->staff('billing'));
        $this->get($this->console("businesses/{$this->alpha->id}/settings"))->assertForbidden();
    }

    public function test_every_owner_list_names_a_real_setting(): void
    {
        $known = array_keys(config('settings_registry'));
        $named = array_merge(config('settings_owners.platform'), array_keys(config('settings_owners.limits')), config('settings_owners.without_effect'));
        $this->assertSame([], array_values(array_diff($named, $known)));
        $this->assertSame([], array_values(array_diff(array_unique(array_column(config('settings_registry'), 'group')), config('settings_owners.order'), ['Business'])));
    }
}
