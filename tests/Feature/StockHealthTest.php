<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Part;
use App\Models\PriceListItem;
use App\Models\StockHealth;
use App\Models\StockLevel;
use App\Services\SalesPostingService;
use App\Services\StockHealthService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Stock health on a fixed set of parts (docs/modules/01-inventory-management/1.11-stock-health.md). */
class StockHealthTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpKits;

    /** A part that came in `$days` ago. */
    private function old(string $number, float $price, float $cost, float $qty, int $days = 400): Part
    {
        $part = $this->stocked($number, $price, $cost, $qty);
        DB::table('stock_ledger')->where('part_id', $part->id)->update(['created_at' => now()->subDays($days)]);

        return $part;
    }

    private function sell(Part $part, float $qty, float $price, int $daysAgo): void
    {
        Carbon::setTestNow(now()->subDays($daysAgo));
        app(SalesPostingService::class)->postInvoice($this->customer, $this->north->id, [['part_id' => $part->id, 'qty' => $qty, 'unit_price' => $price, 'discount_pct' => 0]], [['method' => 'cash', 'amount' => round($qty * $price * 1.15, 2)]], $this->owner->id);
        Carbon::setTestNow();
    }

    private function row(Part $part): ?StockHealth
    {
        return StockHealth::where('part_id', $part->id)->where('branch_id', $this->north->id)->first();
    }

    public function test_each_part_is_in_the_right_list(): void
    {
        $fast = $this->old('FAST', 200, 100, 92); // 90 sold in 180 days = one in two days, 2 left
        $this->sell($fast, 90, 200, 20);
        $much = $this->old('MUCH', 15, 10, 400); // 18 sold = one in ten days, 382 left
        $this->sell($much, 18, 15, 10);
        $slow = $this->old('SLOW', 50, 30, 12);
        $this->sell($slow, 2, 50, 120);
        $dead = $this->old('DEAD', 50, 30, 12);
        $new = $this->old('NEW', 50, 30, 12, 5);
        $gone = $this->old('GONE', 100, 60, 5);
        $this->sell($gone, 5, 100, 30);
        app(StockHealthService::class)->workOut();

        $r = $this->row($fast);
        $this->assertSame(['little', 'A', 4, 90.0, 9000.0], [$r->state, $r->grade, $r->days_left, $r->sold, $r->profit]);
        $r = $this->row($much);
        $this->assertSame(['much', 3820, 364.0, 3640.0, 'C'], [$r->state, $r->days_left, $r->spare_qty, $r->spare_value, $r->grade], 'what is above 180 days: 18');
        $r = $this->row($slow);
        $this->assertSame(['slow', today()->subDays(120)->toDateString(), 10.0], [$r->state, $r->last_sold_on->toDateString(), $r->spare_qty]);
        $this->assertSame(['dead', null, 360.0], [$this->row($dead)->state, $this->row($dead)->days_left, $this->row($dead)->value]);
        $this->assertNull($this->row($new)->state, 'here for five days only');
        $this->assertSame(['little', 0], [$this->row($gone)->state, $this->row($gone)->days_left], 'sold out');

        $gone->update(['is_active' => false]);
        app(StockHealthService::class)->workOut();
        $this->assertNull($this->row($gone)->state, 'no longer sold, so not missed');
        $this->assertSame(StockHealth::count(), StockHealth::select('branch_id', 'part_id')->distinct()->get()->count());
    }

    public function test_what_came_back_is_not_sold_and_moves_are_not_sales(): void
    {
        $part = $this->old('BACK', 100, 60, 20);
        $this->sell($part, 10, 100, 30);
        $ledger = app(StockLedgerService::class);
        $ledger->post($part->id, $this->north, 'RETURN_IN', 4, 60, 'Test', 1);
        $ledger->post($part->id, $this->north, 'TRANSFER_OUT', 3, 60, 'Test', 1);
        $ledger->post($part->id, $this->north, 'ADJUSTMENT_OUT', 1, 60, 'Test', 1);
        app(StockHealthService::class)->workOut();
        $this->assertSame([6.0, 10.0], [$this->row($part)->sold, $this->row($part)->qty]);
    }

    public function test_the_screen_and_the_part_types(): void
    {
        $part = $this->old('DEAD', 100, 30, 10);
        $sold = $this->old('GOOD', 100, 50, 30);
        $this->sell($sold, 10, 100, 10); // profit 500 in 180 days on 1000 in stock = 101 for each 100 in a year
        $sold->update(['category_id' => $type = \App\Models\PartCategory::create(['name' => 'Good T', 'code' => 'GOOD-T'])->id]);
        $this->actingAs($this->owner);
        $this->get(route('inventory.health.index', ['tab' => 'dead']))->assertOk()->assertInertia(fn ($p) => $p->where('rows.data.0.part_number', 'DEAD')->where('rows.data.0.price', 115)->where('rows.data.0.suggested', 80.5)->where('totals.dead', 300)->has('workedAt'));
        $this->get(route('inventory.health.index', ['tab' => 'types']))->assertInertia(fn ($p) => $p->where('types', fn ($t) => collect($t)->firstWhere('id', $type)['return_pct'] === 101));
        $this->get(route('inventory.health.index', ['branch_id' => 'all', 'tab' => 'dead']))->assertOk()->assertInertia(fn ($p) => $p->where('manyBranches', true));
        foreach (['little', 'fast', 'slow', 'much', 'types'] as $tab) {
            $this->get(route('inventory.health.index', ['tab' => $tab]))->assertOk();
            $this->get(route('inventory.health.export', ['tab' => $tab]))->assertOk();
        }

        $this->patch(route('inventory.stock.reorder-levels', StockLevel::where('part_id', $sold->id)->first()), ['reorder_point' => 2, 'reorder_qty' => 5])->assertSessionHasNoErrors();
        $this->post(route('inventory.health.refresh'))->assertRedirect();
        $this->actingAs($this->person('Cashier'))->get(route('inventory.health.index'))->assertForbidden();
        $this->actingAs($this->owner);
        $this->turn('stock.health', false);
        $this->get(route('inventory.health.index'))->assertForbidden();
        $this->artisan('stock:health')->assertSuccessful();
    }

    public function test_clearing_out_never_goes_under_the_cost_without_a_yes(): void
    {
        $part = $this->old('DEAD', 100, 90, 10);
        app(StockHealthService::class)->workOut();
        $row = $this->row($part);
        $clerk = $this->person('Buyer');
        $clerk->roles()->first()->systemRoutes()->syncWithoutDetaching(\App\Models\SystemRoute::where('name', 'sales.clear-out.store')->pluck('id'));
        $price = fn () => (float) PriceListItem::where('part_id', $part->id)->value('price');

        $this->actingAs($clerk)->get(route('inventory.health.index', ['tab' => 'dead']))->assertInertia(fn ($p) => $p->where('rows.data.0.suggested', 103.5)); // the cost, with VAT
        $this->post(route('sales.clear-out.store', $row), ['price' => 103.5])->assertSessionHasNoErrors();
        $this->assertSame(90.0, $price());
        $this->post(route('sales.clear-out.store', $row), ['price' => 57.5])->assertSessionHasErrors('approval');
        $this->assertSame(90.0, $price());
        $this->post(route('sales.clear-out.store', $row), ['price' => 57.5, 'supervisor_username' => $this->owner->email, 'supervisor_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame(50.0, $price());
        $this->assertSame(1, AuditLog::where('action', 'sales.clear_out_below_cost')->count());
        $this->actingAs($this->owner)->post(route('sales.clear-out.store', $row), ['price' => 11.5])->assertSessionHasNoErrors();
        $this->assertSame(2, AuditLog::where('action', 'sales.clear_out_below_cost')->count());
    }
}
