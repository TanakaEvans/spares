<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrencyControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Currency $usd;

    private Currency $zwg;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'Superuser', 'description' => 'All access']);
        $this->admin = User::factory()->create(['password_changed_at' => now()]);
        $this->admin->roles()->attach($role->id);

        $this->usd = Currency::factory()->base()->create(['code' => 'USD']);
        $this->zwg = Currency::factory()->create(['code' => 'ZWG']);
    }

    public function test_page_renders_with_currencies_and_history(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.currencies.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Currencies/Index')
                ->has('currencies', 2)
                ->has('rateHistory')
            );
    }

    public function test_capturing_a_rate(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.currencies.rates.store'), [
                'currency_id' => $this->zwg->id,
                'buy_rate' => 26.0,
                'sell_rate' => 26.5,
                'rate_date' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('exchange_rates', [
            'currency_id' => $this->zwg->id,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_sell_rate_must_be_at_least_buy_rate(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.currencies.rates.store'), [
                'currency_id' => $this->zwg->id,
                'buy_rate' => 27.0,
                'sell_rate' => 26.0,
                'rate_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('sell_rate');
    }

    public function test_base_currency_rejects_rates(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.currencies.rates.store'), [
                'currency_id' => $this->usd->id,
                'buy_rate' => 1,
                'sell_rate' => 1,
                'rate_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('currency_id');
    }

    public function test_future_dated_rates_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.currencies.rates.store'), [
                'currency_id' => $this->zwg->id,
                'buy_rate' => 26,
                'sell_rate' => 26.5,
                'rate_date' => now()->addDay()->toDateString(),
            ])
            ->assertSessionHasErrors('rate_date');
    }

    public function test_toggle_deactivates_non_base_currency(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.toggle', $this->zwg))
            ->assertRedirect();

        $this->assertFalse($this->zwg->fresh()->is_active);
    }

    public function test_base_currency_cannot_be_deactivated(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.toggle', $this->usd))
            ->assertSessionHasErrors();

        $this->assertTrue($this->usd->fresh()->is_active);
    }

    public function test_base_can_be_switched_before_any_journal(): void
    {
        $zar = Currency::factory()->create(['code' => 'ZAR', 'is_active' => true]);

        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.set-base', $zar), ['confirm' => 'ZAR'])
            ->assertRedirect(route('admin.currencies.index'));

        $this->assertTrue($zar->fresh()->is_base);
        $this->assertFalse($this->usd->fresh()->is_base);
    }

    public function test_base_switch_requires_typing_the_code(): void
    {
        $zar = Currency::factory()->create(['code' => 'ZAR', 'is_active' => true]);

        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.set-base', $zar), ['confirm' => 'wrong'])
            ->assertSessionHasErrors('confirm');

        $this->assertFalse($zar->fresh()->is_base);
    }

    public function test_a_way_to_pay_can_be_renamed(): void
    {
        $way = \App\Models\PayWay::factory()->create(['name' => 'EcoCash', 'code' => 'ecocash']);

        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.ways.rename', $way), ['name' => 'EcoCash USD'])
            ->assertRedirect();

        $this->assertSame('EcoCash USD', $way->fresh()->name);
        $this->assertSame('ecocash', $way->fresh()->code, 'The code never changes.');
    }

    public function test_renaming_blocks_duplicate_names(): void
    {
        \App\Models\PayWay::factory()->create(['name' => 'EcoCash']);
        $other = \App\Models\PayWay::factory()->create(['name' => 'InnBucks']);

        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.ways.rename', $other), ['name' => 'EcoCash'])
            ->assertSessionHasErrors('way');

        $this->assertSame('InnBucks', $other->fresh()->name);
    }

    public function test_moving_a_way_swaps_sort_order(): void
    {
        $first = \App\Models\PayWay::factory()->create(['sort_order' => 10, 'is_active' => true]);
        $second = \App\Models\PayWay::factory()->create(['sort_order' => 20, 'is_active' => true]);

        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.ways.move', $first), ['direction' => 'down'])
            ->assertRedirect();

        $this->assertSame(20, (int) $first->fresh()->sort_order);
        $this->assertSame(10, (int) $second->fresh()->sort_order);
    }

    public function test_the_default_till_method_can_be_set(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.ways.default'), ['method' => 'card'])
            ->assertRedirect();

        $this->assertSame('card', app(\App\Services\SettingsService::class)->get('sales.default_payment_method'));
    }

    public function test_the_default_method_rejects_anything_else(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.ways.default'), ['method' => 'bitcoin'])
            ->assertSessionHasErrors('method');
    }

    public function test_base_switch_refused_once_a_journal_exists(): void
    {
        $zar = Currency::factory()->create(['code' => 'ZAR', 'is_active' => true]);

        $year = \App\Models\GlYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $period = \App\Models\GlPeriod::create([
            'year_id' => $year->id, 'period_number' => 1, 'name' => 'Jan 2026',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
        ]);
        \App\Models\GlJournal::create([
            'journal_number' => 'JV-TEST-0001',
            'journal_type' => 'opening',
            'period_id' => $period->id,
            'journal_date' => '2026-01-01',
            'description' => 'Any journal blocks base switch',
            'status' => 'posted',
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.currencies.set-base', $zar), ['confirm' => 'ZAR'])
            ->assertSessionHasErrors('currency');

        $this->assertFalse($zar->fresh()->is_base);
        $this->assertTrue($this->usd->fresh()->is_base);
    }
}
