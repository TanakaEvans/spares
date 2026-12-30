<?php

namespace Tests\Feature;

use App\Models\ApprovedSupplier;
use App\Models\Branch;
use App\Models\DeliveryRun;
use App\Models\Part;
use App\Models\PlannedPrice;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Services\HeadOffice;
use App\Services\PlannedPrices;
use App\Services\PricingService;
use App\Services\ReorderService;
use App\Services\SalesPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** One store supplies the others (docs/modules/01-inventory-management/1.13-head-office.md). North is the store. */
class HeadOfficeTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice {
        setUp as office;
    }

    private Branch $west;

    private Supplier $supplier;

    protected function setUp(): void
    {
        $this->office();
        $this->actingAs($this->owner);
        $this->west = Branch::create(['name' => 'West shop', 'code' => 'WES-01', 'status' => 'active', 'is_main_branch' => false, 'supplied_by_id' => $this->north->id] + $this->north->only('company_id'));
        $this->south->update(['supplied_by_id' => $this->north->id]);
        $this->supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => 'Wholesaler']);
        ApprovedSupplier::create(['part_id' => $this->part->id, 'supplier_id' => $this->supplier->id, 'is_preferred' => true]);
        $this->shelf($this->north, 30, 0, 0);
        $this->shelf($this->south, 8, 10, 20); // needs 20
        $this->shelf($this->west, 0, 10, 25); // needs 25, and is the emptiest
    }

    private function shelf(Branch $at, float $has, float $lowest, float $order, ?Part $part = null): void
    {
        StockLevel::updateOrCreate(['branch_id' => $at->id, 'part_id' => ($part ?? $this->part)->id], ['qty_on_hand' => $has, 'qty_reserved' => 0, 'average_cost' => 40, 'reorder_point' => $lowest, 'reorder_qty' => $order]);
    }

    private function line(Branch $to, float $qty): array
    {
        return ['branch_id' => $to->id, 'part_id' => $this->part->id, 'qty' => $qty];
    }

    public function test_the_emptiest_branch_comes_first_when_there_is_too_little(): void
    {
        $give = app(HeadOffice::class)->share($this->north)->pluck('give', 'branch');
        // West up to its lowest (10), South up to its lowest (2), then West the rest of its 25 (15), then South what is left (3).
        $this->assertEquals([$this->west->id => 25, $this->south->id => 5], $give->sortKeysDesc()->all());
    }

    public function test_a_delivery_from_pick_list_to_shelf(): void
    {
        $this->get(route('inventory.top-up.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Inventory/TopUp/Index')->has('needs', 2)->where('store.id', $this->north->id));
        $this->post(route('inventory.top-up.store'), ['branch_id' => $this->north->id, 'driver' => 'Sipho', 'lines' => [$this->line($this->south, 5), $this->line($this->west, 20)]])->assertRedirect();
        $run = DeliveryRun::firstOrFail();
        $this->assertSame([2, 'open'], [$run->moves()->count(), $run->status]);
        $this->assertEquals(30, StockLevel::where('branch_id', $this->north->id)->where('part_id', $this->part->id)->value('qty_on_hand'));

        // What waits to be sent is not given away twice, and counts as on its way.
        $this->post(route('inventory.top-up.store'), ['branch_id' => $this->north->id, 'lines' => [$this->line($this->west, 6)]])->assertSessionHas('error');
        $this->assertSame([], app(HeadOffice::class)->share($this->north)->where('branch', $this->west->id)->all());

        $this->get(route('inventory.top-up.show', $run))->assertOk()->assertInertia(fn ($p) => $p->has('moves', 2));
        $this->assertStringStartsWith('%PDF', $this->get(route('inventory.top-up.print', $run))->assertOk()->getContent());

        $line = StockTransfer::where('to_branch_id', $this->west->id)->firstOrFail()->lines->first();
        $this->patch(route('inventory.top-up.change', [$run, $line]), ['qty' => 18])->assertSessionHas('success');
        $this->patch(route('inventory.top-up.change', [$run, $line]), ['qty' => 40])->assertSessionHas('error');
        $this->post(route('inventory.top-up.leave', $run))->assertSessionHas('success');
        $this->post(route('inventory.top-up.leave', $run))->assertSessionHas('error');
        $this->assertEquals(7, StockLevel::where('branch_id', $this->north->id)->where('part_id', $this->part->id)->value('qty_on_hand'));
        $this->post(route('inventory.top-up.cancel', $run))->assertSessionHas('error');

        $this->post(route('inventory.transfers.receive', $line->transfer_id));
        $this->assertEquals(18, StockLevel::where('branch_id', $this->west->id)->where('part_id', $this->part->id)->value('qty_on_hand'));
    }

    public function test_a_cancelled_delivery_moves_nothing(): void
    {
        $this->post(route('inventory.top-up.store'), ['branch_id' => $this->north->id, 'lines' => [$this->line($this->west, 20)]]);
        $this->post(route('inventory.top-up.cancel', DeliveryRun::first()))->assertRedirect(route('inventory.top-up.index'));
        $this->assertSame(['cancelled'], StockTransfer::pluck('status')->all());
        $this->assertEquals(25, app(HeadOffice::class)->share($this->north)->firstWhere('branch', $this->west->id)['give']);
    }

    public function test_a_store_only_sends_to_its_own_branches(): void
    {
        $this->west->update(['supplied_by_id' => null]);
        $this->post(route('inventory.top-up.store'), ['branch_id' => $this->north->id, 'lines' => [$this->line($this->west, 1)]])->assertSessionHas('error');
        $this->assertSame(0, DeliveryRun::count());
        $clerk = $this->person('Inventory Clerk', $this->south);
        $this->actingAs($clerk)->post(route('inventory.top-up.store'), ['branch_id' => $this->north->id, 'lines' => [$this->line($this->south, 1)]])->assertForbidden();
    }

    public function test_one_order_for_all_branches(): void
    {
        $own = Part::factory()->create(['part_number' => 'EAST-1']);
        $east = Branch::create(['name' => 'East shop', 'code' => 'EAS-01', 'status' => 'active', 'is_main_branch' => false] + $this->north->only('company_id'));
        ApprovedSupplier::create(['part_id' => $own->id, 'supplier_id' => $this->supplier->id, 'is_preferred' => true]);
        $this->shelf($east, 0, 4, 6, $own);
        $rows = app(HeadOffice::class)->toBuy(Branch::pluck('id')->all())->keyBy('part_number');
        // 45 needed, 30 in the store: 15 for South, delivered to the store. East buys for itself.
        $this->assertSame([$this->north->id, 15.0, 'South shop'], [$rows['OFFICE-1']['branch_id'], $rows['OFFICE-1']['qty'], $rows['OFFICE-1']['for'][0]['name']]);
        $this->assertSame([$east->id, 6.0], [$rows['EAST-1']['branch_id'], $rows['EAST-1']['qty']]);

        $this->get(route('purchasing.group-orders.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Purchasing/GroupOrders')->has('rows', 2));
        $this->post(route('purchasing.group-orders.store'), ['rows' => $rows->map(fn ($r) => ['branch_id' => $r['branch_id'], 'part_id' => $r['part_id'], 'qty' => $r['qty'], 'supplier_id' => $r['supplier_id']])->values()->all()])->assertRedirect(route('purchasing.orders.index'));
        $this->assertEqualsCanonicalizing([$this->north->id, $east->id], PurchaseOrder::pluck('branch_id')->all());
        $this->assertCount(0, app(HeadOffice::class)->toBuy(Branch::pluck('id')->all()), 'what is on order is not ordered again');
    }

    public function test_what_to_order_knows_what_is_on_its_way(): void
    {
        $before = app(ReorderService::class)->belowReorder($this->south->id)->first();
        $this->assertSame([false, 0.0], [$before['enough'], $before['coming']]);
        app(ReorderService::class)->createOrders($this->south->id, [['part_id' => $this->part->id, 'qty' => 20, 'supplier_id' => $this->supplier->id]], $this->owner->id);
        $after = app(ReorderService::class)->belowReorder($this->south->id)->first();
        $this->assertSame([true, 20.0], [$after['enough'], $after['coming']]);
    }

    public function test_a_branch_has_its_own_prices(): void
    {
        $list = PriceList::create(['name' => 'City prices', 'type' => 'custom', 'is_active' => true]);
        PriceListItem::create(['price_list_id' => $list->id, 'part_id' => $this->part->id, 'price' => 120]);
        $this->patch(route('admin.branches.update', $this->south), $this->south->only('name') + ['price_list_id' => $list->id])->assertSessionHasNoErrors();
        $pricing = app(PricingService::class);
        foreach ([[$this->south->id, 120.0], [$this->north->id, 100.0]] as [$branch, $price]) {
            $this->assertSame($price, $pricing->resolve($this->part, null, $branch)['price']);
            $this->assertSame($price, $pricing->many([$this->part->id], null, $branch)[$this->part->id]['price']);
        }
        $list->update(['is_active' => false]);
        $this->assertSame(100.0, $pricing->resolve($this->part, null, $this->south->id)['price']);
    }

    public function test_no_branch_supplies_itself_in_a_circle(): void
    {
        $this->patch(route('admin.branches.update', $this->north), $this->north->only('name') + ['supplied_by_id' => $this->south->id])->assertSessionHasErrors('supplied_by_id');
        $this->patch(route('admin.branches.update', $this->north), $this->north->only('name') + ['supplied_by_id' => $this->north->id])->assertSessionHasErrors('supplied_by_id');
    }

    public function test_a_price_starts_on_its_day(): void
    {
        $list = PriceList::where('is_default', true)->first();
        $day = today()->addDays(3)->toDateString();
        $this->post(route('sales.price-lists.planned.store', $list), ['from_day' => today()->toDateString(), 'percent' => 10])->assertSessionHasErrors('from_day');
        $this->post(route('sales.price-lists.planned.store', $list), ['from_day' => $day, 'percent' => 10])->assertSessionHas('success');
        $this->post(route('sales.price-lists.planned.store', $list), ['from_day' => $day, 'part_id' => $this->part->id, 'price' => 115])->assertSessionHas('success');
        $this->assertSame(1, PlannedPrice::where('part_id', $this->part->id)->count());
        $this->get(route('sales.price-lists.show', $list))->assertOk()->assertInertia(fn ($p) => $p->where('planned.0.day', $day));

        $this->assertSame(0, app(PlannedPrices::class)->apply());
        $this->travel(4)->days(); // the computer was off on the day itself
        $this->artisan('prices:start')->assertSuccessful();
        $this->assertSame(115.0, app(PricingService::class)->priceFor($this->part));
        $this->assertSame(0, app(PlannedPrices::class)->apply());

        app(PlannedPrices::class)->plan($list, $this->part->id, 150, $later = today()->addDay()->toDateString(), null);
        $this->delete(route('sales.price-lists.planned.destroy', $list), ['from_day' => $later]);
        $this->travel(2)->days();
        app(PlannedPrices::class)->apply();
        $this->assertSame(115.0, app(PricingService::class)->priceFor($this->part));
    }

    public function test_a_franchise_shop_pays_a_part_of_its_sales(): void
    {
        $this->south->update(['royalty_pct' => 5]);
        $invoice = $this->sale($this->south, 4);
        $this->sale($this->north, 1);
        app(SalesPostingService::class)->postCreditNote($invoice, [['line_id' => $invoice->lines->first()->id, 'qty' => 1]], 'refund_cash', 'wrong part', $this->owner->id);
        $this->get(route('reports.franchise-fees', ['from' => today()->toDateString(), 'to' => today()->toDateString()]))->assertOk()
            ->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.sales', 300)->where('rows.0.fee', 15));
        $this->assertStringContainsString('300.00', $this->get(route('reports.franchise-fees.export', ['from' => today()->toDateString(), 'to' => today()->toDateString()]))->streamedContent());
    }
}
