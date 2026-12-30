<?php

namespace Tests\Feature;

use App\Models\BinLocation;
use App\Models\GoodsReceivedNote;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockTake;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockLedgerService;
use App\Services\StockTakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/01-inventory-management/1.12-phone.md */
class PhoneStockTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice { setUp as office; }

    private StockTake $take;

    private User $thabo;

    private User $lerato;

    protected function setUp(): void
    {
        $this->office();
        foreach (['A-01', 'B-07'] as $code) {
            BinLocation::create(['branch_id' => $this->north->id, 'code' => $code, 'is_active' => true]);
        }
        StockLevel::where('branch_id', $this->north->id)->update(['bin_location_id' => BinLocation::where('code', 'A-01')->value('id')]);
        $this->take = app(StockTakeService::class)->start($this->north->id, 'full', [], $this->owner->id);
        $this->thabo = $this->person('Inventory Clerk', $this->north);
        $this->lerato = $this->person('Inventory Clerk', $this->north);
    }

    private function counted(User $by, float $qty, array $more = [])
    {
        return $this->actingAs($by)->postJson(route('inventory.phone.save', $this->take), $more + ['part_id' => $this->part->id, 'shelf' => 'A-01', 'qty' => $qty, 'how' => 'new', 'key' => uniqid('k', true)]);
    }

    private function line()
    {
        return $this->take->lines()->where('part_id', $this->part->id)->first();
    }

    public function test_two_people_count_the_same_part_and_nobody_writes_over_the_other(): void
    {
        $this->counted($this->thabo, 30)->assertOk()->assertJson(['total' => 30]);
        $first = $this->counted($this->lerato, 18)->assertStatus(409)->json('counted');
        $this->assertSame([30, $this->thabo->name, 'A-01'], [$first[0]['qty'], $first[0]['by'], $first[0]['shelf']]);
        $this->assertSame(30.0, (float) $this->line()->counted_qty);

        // Another shelf is no question; the same shelf is added only knowingly.
        $this->counted($this->lerato, 5, ['shelf' => 'B-07'])->assertOk()->assertJson(['total' => 35]);
        $this->counted($this->lerato, 15, ['how' => 'add', 'after' => $first[0]['id']])->assertOk()->assertJson(['total' => 50]);

        // Thabo saw only his own count before he pressed "mine is right": he is asked again, now with both.
        $now = $this->counted($this->thabo, 29, ['how' => 'replace', 'after' => $first[0]['id']])->assertStatus(409)->json('counted');
        $this->assertCount(2, $now);
        $this->counted($this->thabo, 45, ['how' => 'replace', 'after' => $now[1]['id']])->assertOk()->assertJson(['total' => 50]);
        $this->assertSame(2, $this->line()->counts()->count());
    }

    public function test_the_same_count_sent_twice_is_saved_once_and_can_be_taken_back_by_its_owner(): void
    {
        $id = $this->counted($this->thabo, 12, ['key' => 'same'])->assertOk()->json('count');
        $this->counted($this->thabo, 12, ['key' => 'same'])->assertOk()->assertJson(['total' => 12, 'count' => $id]);
        $this->actingAs($this->lerato)->deleteJson(route('inventory.phone.take-back', [$this->take, $id]))->assertForbidden();
        $this->actingAs($this->thabo)->deleteJson(route('inventory.phone.take-back', [$this->take, $id]))->assertOk();
        $this->assertNull($this->line()->counted_qty);
        $this->counted($this->thabo, -1)->assertStatus(422);
        app(StockTakeService::class)->moveToReview($this->take);
        $this->counted($this->thabo, 12)->assertStatus(422)->assertJsonPath('message', 'This count is closed. Nothing can be counted any more.');
    }

    public function test_selling_goes_on_while_people_count(): void
    {
        $this->sale($this->north, 4); // 46 left, before anybody counted
        $this->counted($this->thabo, 40)->assertOk();
        $this->counted($this->lerato, 6, ['shelf' => 'B-07'])->assertOk();
        $this->assertSame([46.0, 46.0, false], [(float) $this->line()->system_qty, (float) $this->line()->counted_qty, $this->line()->moved()]);
        $this->sale($this->north, 3); // after the count: no difference either
        app(StockTakeService::class)->post($this->take, $this->owner->id);
        $this->assertNull($this->take->fresh()->adjustment_id);
        $this->assertSame(43.0, (float) StockLevel::where('branch_id', $this->north->id)->where('part_id', $this->part->id)->value('qty_on_hand'));
        $this->assertCount(0, app(StockLedgerService::class)->verifyIntegrity());
    }

    public function test_goods_that_moved_between_two_shelves_are_counted_again_and_the_pc_has_the_last_word(): void
    {
        $this->counted($this->thabo, 40)->assertOk();
        $this->sale($this->north, 2);
        $this->counted($this->lerato, 8, ['shelf' => 'B-07'])->assertOk();
        $this->actingAs($this->owner)->get(route('inventory.stock-takes.show', $this->take))->assertInertia(fn (Assert $p) => $p->where('take.lines.0.moved', true)->has('take.lines.0.counts', 2)->has('phone.code'));
        $this->patch(route('inventory.stock-takes.count', [$this->take, $this->line()]), ['counted_qty' => 48])->assertSessionHasNoErrors();
        $this->assertSame([48.0, 1, false], [(float) $this->line()->counted_qty, $this->line()->counts()->count(), $this->line()->moved()]);
    }

    public function test_scanning_finds_shelves_parts_and_learns_a_new_code(): void
    {
        $new = Part::factory()->create(['part_number' => 'NEW-9', 'barcode_ean' => null]);
        $find = fn (string $code) => $this->actingAs($this->thabo)->getJson(route('inventory.phone.find', [$this->take, 'code' => $code]))->assertOk();
        $find('B-07')->assertExactJson(['shelf' => 'B-07']);
        $found = $find('OFFICE-1')->assertJsonPath('part.shelf', 'A-01')->assertJsonPath('part.counts', []);
        $this->assertStringNotContainsString('50', json_encode($found->json('part'))); // never how many there should be
        $find('6001234567890')->assertJson(['part' => null, 'matches' => []]);

        $this->postJson(route('inventory.phone.remember'), ['part_id' => $new->id, 'code' => '6001234567890'])->assertOk();
        $find('6001234567890')->assertJsonPath('part.part_number', 'NEW-9');
        $this->postJson(route('inventory.phone.remember'), ['part_id' => $this->part->id, 'code' => '6001234567890'])->assertStatus(422);

        // It was not on the list of this count: it comes on it.
        $this->counted($this->thabo, 3, ['part_id' => $new->id])->assertOk();
        $this->assertSame(0.0, (float) $this->take->lines()->where('part_id', $new->id)->value('system_qty'));
        $left = fn (string $shelf) => $this->getJson(route('inventory.phone.left', [$this->take, 'shelf' => $shelf]))->json('left');
        $this->assertSame([1, 0], [$left('A-01'), $left('B-07')]);
    }

    public function test_goods_are_received_by_scanning(): void
    {
        $order = PurchaseOrder::create(['po_number' => 'PO-PHONE', 'supplier_id' => Supplier::create(['supplier_number' => 'SUP-1', 'name' => 'Parts Ltd', 'is_active' => true])->id, 'branch_id' => $this->north->id, 'status' => 'submitted', 'order_date' => now(), 'currency_code' => 'ZAR', 'exchange_rate' => 1]);
        $line = $order->lines()->create(['part_id' => $this->part->id, 'description' => 'Brake pads', 'qty_ordered' => 10, 'unit_cost' => 40, 'line_total' => 400]);
        $this->actingAs($this->thabo)->get(route('inventory.phone.index'))->assertInertia(fn (Assert $p) => $p->has('takes', 1)->has('orders', 1));
        $this->get(route('purchasing.grns.phone', $order))->assertInertia(fn (Assert $p) => $p->where('lines.0.due', 10)->where('lines.0.shelf', 'A-01')->where('lines.0.codes.0', 'OFFICE-1')->missing('lines.0.unit_cost'));
        $this->post(route('purchasing.grns.store', $order), ['lines' => [['po_line_id' => $line->id, 'qty_received' => 6]]])->assertSessionHasNoErrors();
        $this->assertSame(1, GoodsReceivedNote::count());
        $this->get(route('purchasing.grns.phone', $order))->assertInertia(fn (Assert $p) => $p->where('lines.0.due', 4));
    }

    public function test_another_branch_other_people_and_the_switch(): void
    {
        $south = $this->person('Inventory Clerk', $this->south);
        $this->assertContains($this->counted($south, 1)->status(), [403, 404]);
        $this->actingAs($this->person('Cashier', $this->north))->get(route('inventory.phone.index'))->assertForbidden();
        $this->setSetting('feature.stock.phone', false);
        $this->counted($this->thabo, 1)->assertForbidden();
        $this->actingAs($this->owner)->get(route('inventory.stock-takes.show', $this->take))->assertInertia(fn (Assert $p) => $p->where('phone', null));
    }
}
