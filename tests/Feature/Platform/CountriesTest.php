<?php

namespace Tests\Feature\Platform;

use App\Exceptions\SettingLockedException;
use App\Models\Company;
use App\Models\Currency;
use App\Models\LabourCode;
use App\Platform\Models\Announcement;
use App\Platform\Models\CountryValue;
use App\Platform\Services\ProvisionBusiness;
use App\Services\CountryService;
use App\Services\CurrencyService;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Support\Carbon;
use Tests\Support\ConsoleLogin;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** A law change is written once, checked by a second person, and starts by itself on its day. */
class CountriesTest extends TestCase
{
    use ConsoleLogin;
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        Carbon::setTestNow('2026-12-22 10:00:00');
        $this->makeShops(false);
        $this->alpha->within(fn () => Company::firstOrFail()->update(['country' => 'Zimbabwe']));
        $this->beta->within(fn () => Company::firstOrFail()->update(['country' => 'South Africa']));
    }

    private function vat($shop): float
    {
        return $shop->within(function () {
            app(CountryService::class)->forget(); // as after the minute that shops keep our values

            return app(PricingService::class)->vatRate();
        });
    }

    private array $change = ['country' => 'ZW', 'key' => 'tax.vat_rate_default', 'value' => 16, 'starts_on' => '2027-01-01', 'source' => 'Finance Act 2027', 'reason' => 'New budget'];

    public function test_each_shop_has_the_rate_of_its_country_and_cannot_change_it(): void
    {
        $this->assertSame([15.5, 15.0], [$this->vat($this->alpha), $this->vat($this->beta)]);
        $this->alpha->within(function () {
            $this->expectException(SettingLockedException::class);
            app(SettingsService::class)->set('tax.vat_rate_default', 10);
        });
    }

    public function test_a_change_needs_a_second_person_and_starts_on_its_day_in_that_country_only(): void
    {
        $first = $this->staff();
        $this->asStaff($first)->post($this->console('countries'), $this->change)->assertSessionHasNoErrors()->assertSessionHas('success');
        $change = CountryValue::sole();
        $this->asStaff($first)->post($this->console("countries/{$change->id}"), ['agree' => true])->assertSessionHas('error');
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->assertSame(15.5, $this->vat($this->alpha), 'nobody has checked it');
        Carbon::setTestNow('2026-12-22 10:00:00');

        $this->asStaff($this->staff())->post($this->console("countries/{$change->id}"), ['agree' => true])->assertSessionHas('success');
        $news = Announcement::sole();
        $this->assertSame(['country', 'ZW', '2026-12-25'], [$news->audience, $news->audience_value, $news->starts_at->toDateString()]);

        Carbon::setTestNow('2026-12-31 23:59:00');
        $this->assertSame(15.5, $this->vat($this->alpha));
        Carbon::setTestNow('2027-01-01 00:00:30');
        $this->assertSame([16.0, 15.0], [$this->vat($this->alpha), $this->vat($this->beta)]);
        $this->alpha->within(fn () => $this->assertEquals(15.5, app(CountryService::class)->value('tax.vat_rate_default', '2026-12-31'), 'an old day keeps its rate'));
        $this->asStaff($this->staff())->post($this->console("countries/{$change->id}/take-back"), ['reason' => 'x'])->assertSessionHas('error');
    }

    public function test_an_agreed_change_can_be_taken_back_before_its_day(): void
    {
        $this->asStaff($this->staff())->post($this->console('countries'), $this->change);
        $change = CountryValue::sole();
        $this->asStaff($this->staff())->post($this->console("countries/{$change->id}"), ['agree' => true]);
        $this->asStaff($this->staff())->post($this->console("countries/{$change->id}/take-back"), ['reason' => 'Parliament said no'])->assertSessionHas('success');
        Carbon::setTestNow('2027-01-01 10:00:00');
        $this->assertSame(15.5, $this->vat($this->alpha));
        $this->assertSame(0, Announcement::count());
    }

    public function test_wrong_changes_are_refused_and_the_page_opens_only_for_those_who_may(): void
    {
        $this->asStaff($this->staff());
        foreach ([['starts_on' => '2026-12-22'], ['value' => 'much'], ['country' => 'XX'], ['key' => 'sales.quote_expiry_days'], ['source' => '']] as $wrong) {
            $this->post($this->console('countries'), $wrong + $this->change)->assertSessionHasErrors(array_key_first($wrong));
        }
        $this->assertSame(0, CountryValue::count());
        $this->get($this->console('countries'))->assertOk()->assertInertia(fn ($p) => $p->component('Countries', false)->has('countries', 2));
        $this->asStaff($this->staff('support'))->get($this->console('countries'))->assertForbidden();
    }

    public function test_every_pack_is_complete_and_its_values_are_in_order(): void
    {
        foreach (config('countries.packs') as $code => $pack) {
            $this->assertContains($pack['timezone'], timezone_identifiers_list(), $code);
            $this->assertContains($pack['currency'], $pack['currencies'], $code);
            foreach (config('countries.locked') as $key) {
                $this->assertNotEmpty($pack['dated'][$key], "{$code} must say {$key}");
            }
            foreach ($pack['dated'] as $key => $changes) {
                $this->assertArrayHasKey($key, config('settings_registry'));
                $days = array_column($changes, 'from');
                $sorted = $days;
                sort($sorted);
                $this->assertSame($sorted, $days, "{$code} {$key}");
            }
        }
    }

    public function test_a_new_zimbabwe_shop_is_ready_in_us_dollars_without_touching_a_setting(): void
    {
        $shop = app(ProvisionBusiness::class)->create(['name' => 'Mbare Spares', 'slug' => 'mbare', 'owner_name' => 'T', 'owner_email' => 't@example.test', 'country' => 'ZW'])['business'];
        $shop->within(function () {
            $this->assertSame('USD', app(CurrencyService::class)->base()->code);
            $this->assertSame(['Zimbabwe', 'USD'], array_values(Company::firstOrFail()->only('country', 'currency')));
            $this->assertEqualsCanonicalizing(['USD', 'ZWG', 'ZAR'], Currency::where('is_active', true)->pluck('code')->all());
            $this->assertSame(15.5, app(PricingService::class)->vatRate());
            $this->assertEquals(2000, app(SettingsService::class)->get('purchasing.po_approval_threshold'));
            $this->assertLessThan(60, (float) LabourCode::max('default_rate'));
        });
        $this->beta->within(function () {
            $this->assertSame('ZAR', app(CurrencyService::class)->base()->code);
            $this->assertEquals(20000, app(SettingsService::class)->get('purchasing.po_approval_threshold'));
        });
    }

    public function test_one_clock_is_right_for_every_country_we_have(): void
    {
        foreach (config('countries.packs') as $code => $pack) {
            foreach (['2026-01-15', '2026-07-15'] as $day) {
                $this->assertSame(Carbon::parse($day, config('app.timezone'))->utcOffset(), Carbon::parse($day, $pack['timezone'])->utcOffset(), "{$code} needs a clock per shop: see config/app.php");
            }
        }
    }
}
