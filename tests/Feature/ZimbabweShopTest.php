<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Services\CountryService;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** A shop follows the country in its Company details, also on its own server. */
class ZimbabweShopTest extends TestCase
{
    use RefreshDatabase;

    public function test_vat_follows_the_country_and_the_day(): void
    {
        $vat = fn () => app(PricingService::class)->vatRate();
        $company = Company::create(['name' => 'Harare Spares', 'country' => 'Zimbabwe']);
        Carbon::setTestNow('2025-12-31 23:00');
        $this->assertSame(15.0, $vat());
        Carbon::setTestNow('2026-01-01 00:01');
        $this->assertSame(15.5, $vat());

        $company->update(['country' => 'South Africa']);
        $this->assertSame(15.0, $vat());
        $company->update(['country' => 'Zambia']);
        $this->assertNull(app(CountryService::class)->code());
        app(SettingsService::class)->set('tax.vat_rate_default', 16);
        $this->assertSame(16.0, $vat(), 'a country without a pack: the shop says it itself');
    }

    public function test_a_free_country_value_is_only_a_start(): void
    {
        Company::create(['name' => 'Harare Spares', 'country' => 'Zimbabwe']);
        $settings = app(SettingsService::class);
        $this->assertSame(['value' => '263', 'source' => 'country'], $settings->resolve('money.phone_country_code'));
        $settings->set('money.phone_country_code', '27');
        $this->assertSame(['value' => '27', 'source' => 'business'], $settings->resolve('money.phone_country_code'));
        $vat = collect($settings->all())->firstWhere('key', 'tax.vat_rate_default');
        $this->assertTrue($vat['locked']);
        $this->assertStringContainsString('Zimbabwe, since 1 January 2026', $vat['note']);
    }
}
