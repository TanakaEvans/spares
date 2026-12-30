<?php

namespace Tests\Feature;

use App\Models\LostSale;
use App\Models\StockLevel;
use App\Services\LostSalesService;
use App\Services\ReorderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

class LostSalesTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    public function test_words_that_find_nothing_are_kept_once(): void
    {
        $lost = app(LostSalesService::class);
        foreach (['pra', 'prado', 'prado wiper', 'prado wip', 'ab'] as $typed) {
            $lost->searched($typed, $this->north->id, $this->owner->id);
        }
        $this->assertSame(['prado wiper'], LostSale::pluck('search_text')->all());
        $lost->searched('tractor pump', $this->north->id, $this->owner->id);
        $this->assertSame(2, LostSale::count());
    }

    public function test_out_of_stock_requests_reach_what_to_order(): void
    {
        $this->actingAs($this->owner)->postJson(route('inventory.asked-for.store'), ['reason' => 'out_of_stock', 'part_id' => $this->filter->id, 'qty' => 3])->assertOk();
        $this->assertSame(100.0, (float) LostSale::firstOrFail()->price_at_time);
        $this->post(route('inventory.asked-for.stock', $this->filter), ['lowest' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10.0, (float) StockLevel::where('part_id', $this->filter->id)->where('branch_id', $this->north->id)->value('reorder_point'));
        $row = app(ReorderService::class)->belowReorder($this->north->id)->firstWhere('part_id', $this->filter->id);
        $this->assertSame([3.0, 17.0], [(float) $row['missed'], (float) $row['suggested_qty']]);
        $this->get(route('inventory.asked-for.index'))->assertOk()->assertInertia(fn ($p) => $p->where('parts.0.times', 1)->where('parts.0.worth', 300));
    }

    public function test_switched_off_nothing_is_written(): void
    {
        $this->turn('sales.lost_sales', false);
        app(LostSalesService::class)->searched('prado wiper', $this->north->id, $this->owner->id);
        $this->assertSame(0, LostSale::count());
        $this->actingAs($this->owner)->get(route('inventory.asked-for.index'))->assertForbidden();
    }
}
