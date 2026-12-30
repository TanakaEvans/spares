<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Services\GrnPostingService;
use App\Services\ReorderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Bought by the drum of 200, kept and sold by the litre (Module 2.11). */
class BulkUnitTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private function supplier(): Supplier
    {
        return Supplier::create(['supplier_number' => 'S-1', 'name' => 'Oil Supplier', 'is_active' => true, 'payment_terms_days' => 30]);
    }

    public function test_a_drum_comes_in_as_litres_at_the_cost_of_a_litre(): void
    {
        $this->stockIntoBooks();
        $drum = UnitOfMeasure::firstOrFail();
        $this->oil->buyingUnits()->create(['unit_id' => $drum->id, 'factor' => 200, 'is_buying_default' => true]);
        $supplier = $this->supplier();
        $this->actingAs($this->owner)->post(route('purchasing.orders.store'), ['supplier_id' => $supplier->id, 'branch_id' => $this->north->id, 'as_draft' => false,
            'lines' => [['part_id' => $this->oil->id, 'qty' => 2, 'unit_cost' => 9000, 'by_unit' => true]]])->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();
        $this->assertSame([$drum->name, 200.0, 18000.0], [$po->lines[0]->buy_unit, (float) $po->lines[0]->buy_factor, (float) $po->total]);
        $this->get(route('purchasing.orders.show', $po))->assertOk();
        $this->get(route('purchasing.grns.create', $po))->assertOk();

        $grn = app(GrnPostingService::class)->receive($po, [['po_line_id' => $po->lines[0]->id, 'qty_received' => 2]]);
        $level = StockLevel::where('part_id', $this->oil->id)->where('branch_id', $this->north->id)->first();
        $this->assertSame(423.0, (float) $level->qty_on_hand);
        $this->assertEqualsWithDelta((23 * 50 + 18000) / 423, (float) $level->average_cost, 0.001);
        $this->assertSame(18000.0, $this->book('2120'));
        $this->get(route('purchasing.grns.show', $grn))->assertOk();
        $this->assertBooksAgree();
    }

    public function test_what_to_order_asks_for_whole_drums(): void
    {
        $this->oil->buyingUnits()->create(['unit_id' => UnitOfMeasure::value('id'), 'factor' => 200, 'is_buying_default' => true]);
        $order = app(ReorderService::class)->createOrders($this->north->id, [['part_id' => $this->oil->id, 'qty' => 210, 'supplier_id' => $this->supplier()->id]], $this->owner->id)->first();
        $this->assertSame(2.0, (float) $order->lines[0]->qty_ordered);
        $this->assertSame(200.0, (float) $order->lines[0]->buy_factor);
    }

    public function test_the_part_form_keeps_how_we_buy_it(): void
    {
        $data = $this->oil->only('part_number', 'description', 'category_id', 'unit_id') + ['is_oem' => false, 'buy_unit_id' => UnitOfMeasure::value('id'), 'buy_factor' => 208, 'deposit_amount' => 150, 'sold_by_measure' => true];
        $this->actingAs($this->owner)->patch(route('inventory.parts.update', $this->oil), $data)->assertSessionHasNoErrors();
        $this->assertSame(208.0, (float) $this->oil->buyingUnits()->first()->factor);
        $this->assertSame(150.0, (float) $this->oil->fresh()->deposit_amount);
        $this->get(route('inventory.parts.edit', $this->oil))->assertOk();
        $this->patch(route('inventory.parts.update', $this->oil), ['buy_unit_id' => null, 'buy_factor' => null] + $data)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->oil->buyingUnits()->count());
    }
}
