<?php

namespace Tests\Feature;

use App\Exceptions\KitException;
use App\Models\StockLevel;
use App\Services\KitAssemblyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

class PackedKitTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private function level(int $part): ?StockLevel
    {
        return StockLevel::where('part_id', $part)->where('branch_id', $this->north->id)->first();
    }

    public function test_packing_and_opening_moves_stock_but_not_its_worth(): void
    {
        $this->stockIntoBooks();
        $this->turn('stock.packed_kits', true);
        $box = $this->stocked('BOX-1', 600, 0, 0);
        $this->kit->update(['box_part_id' => $box->id]);
        $this->actingAs($this->owner)->get(route('inventory.kit-packing.index'))->assertOk();
        $this->post(route('inventory.kit-packing.store', $this->kit), ['boxes' => 3])->assertSessionHasNoErrors();

        $this->assertSame(3.0, (float) $this->level($box->id)->qty_on_hand);
        $this->assertEqualsWithDelta(290, (float) $this->level($box->id)->average_cost, 0.001);
        $this->assertSame(8.0, (float) $this->level($this->oil->id)->qty_on_hand);
        $this->assertBooksAgree();

        $this->post(route('inventory.kit-packing.store', $this->kit), ['boxes' => 2, 'open' => true])->assertSessionHasNoErrors();
        $this->assertSame(18.0, (float) $this->level($this->oil->id)->qty_on_hand);
        $this->assertBooksAgree();

        $this->post(route('inventory.kit-packing.store', $this->kit), ['boxes' => 50])->assertSessionHasErrors('boxes');
        $this->assertSame(1.0, (float) $this->level($box->id)->qty_on_hand);
    }

    public function test_a_kit_with_a_choice_cannot_be_packed(): void
    {
        $this->kit->update(['box_part_id' => $this->stocked('BOX-2', 600, 0, 0)->id]);
        $this->kit->lines()->create(['type' => 'choose', 'category_id' => $this->oil->category_id, 'qty' => 1]);
        $this->expectException(KitException::class);
        app(KitAssemblyService::class)->pack($this->kit->fresh(), $this->north->id, 1, null);
    }
}
