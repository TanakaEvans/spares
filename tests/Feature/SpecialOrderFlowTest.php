<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\SpecialOrder;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Services\GrnPostingService;
use App\Services\SpecialOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Order it for the customer: deposit, buy, receive, tell, collect. */
class SpecialOrderFlowTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private function ask(float $qty = 8, float $deposit = 400): SpecialOrder
    {
        $this->stockIntoBooks();
        $this->actingAs($this->owner)->post(route('sales.special-orders.store'), ['customer_id' => $this->customer->id, 'lines' => [['part_id' => $this->filter->id, 'qty' => $qty]], 'deposit' => $deposit, 'deposit_method' => 'cash'])->assertSessionHasNoErrors();

        return SpecialOrder::latest('id')->firstOrFail();
    }

    private function buyIt(): PurchaseOrder
    {
        $supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => 'Filters', 'is_active' => true, 'payment_terms_days' => 30]);
        $line = app(SpecialOrderService::class)->toOrder($this->north->id)->first();
        $this->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => [['part_id' => $line->part_id, 'qty' => $line->still_to_buy, 'supplier_id' => $supplier->id, 'customer_line_id' => $line->id]]])->assertSessionHasNoErrors();

        return PurchaseOrder::latest('id')->firstOrFail();
    }

    public function test_from_deposit_to_collected(): void
    {
        $special = $this->ask(); // 6 are here, 2 must come
        $order = $special->order;
        $this->assertSame([6.0, 2.0], [(float) StockLevel::where('part_id', $this->filter->id)->value('qty_reserved'), (float) $order->lines[0]->qty_waiting]);
        $this->assertSame([400.0, 400.0], [$this->book('2320'), $this->book('1110')]);
        $this->get(route('inventory.reorder.index'))->assertOk()->assertInertia(fn ($p) => $p->where('forCustomers.0.suggested_qty', 2)->where('forCustomers.0.customer', $this->customer->name));

        $po = $this->buyIt();
        $this->assertCount(0, app(SpecialOrderService::class)->toOrder($this->north->id)); // not ordered twice
        $this->post(route('sales.orders.fulfil', $order), ['payments' => [['method' => 'cash', 'amount' => 520]]])->assertSessionHasErrors('fulfil');

        app(GrnPostingService::class)->receive($po, [['po_line_id' => $po->lines[0]->id, 'qty_received' => 2]]);
        $this->assertSame('here', $special->fresh()->status);
        $this->assertSame(8.0, (float) StockLevel::where('part_id', $this->filter->id)->value('qty_reserved'));
        $this->get(route('sales.special-orders.index'))->assertOk()->assertInertia(fn ($p) => $p->where('orders.0.left', 520)->has('orders.0.whatsapp'));
        $this->post(route('sales.special-orders.told', $special))->assertSessionHasNoErrors();
        $this->get(route('sales.orders.show', $order))->assertOk();

        $this->post(route('sales.orders.fulfil', $order), ['payments' => [['method' => 'card', 'amount' => 520]]])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->book('2320'));
        $this->assertSame(['collected', 'used'], [$special->fresh()->status, $special->fresh()->deposit_state]);
        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        foreach (['show', 'print', 'receipt'] as $page) {
            $this->get(route("sales.invoices.{$page}", $invoice))->assertOk();
        }
        $this->assertBooksAgree();
    }

    public function test_a_part_we_never_bought_is_not_ordered_for_nothing(): void
    {
        $new = $this->stocked('NEVER-1', 500, 0, 0);
        $this->actingAs($this->owner)->post(route('sales.special-orders.store'), ['customer_id' => $this->customer->id, 'lines' => [['part_id' => $new->id, 'qty' => 1]], 'deposit' => 0])->assertSessionHasNoErrors();
        $supplier = Supplier::create(['supplier_number' => 'S-2', 'name' => 'Rare parts', 'is_active' => true, 'payment_terms_days' => 30]);
        $this->post(route('inventory.reorder.preferred-supplier'), ['part_id' => $new->id, 'supplier_id' => $supplier->id]);
        $this->get(route('inventory.reorder.index'))->assertInertia(fn ($p) => $p->where('forCustomers.0.needs_cost', true));

        $row = ['part_id' => $new->id, 'qty' => 1, 'supplier_id' => $supplier->id, 'customer_line_id' => SpecialOrder::latest('id')->first()->order->lines[0]->id];
        $this->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => [$row]])->assertSessionHasErrors('rows');
        $this->assertSame(0, PurchaseOrder::count());
        $this->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => [$row + ['cost' => 300]]])->assertSessionHasNoErrors();
        $this->assertSame(300.0, (float) PurchaseOrder::firstOrFail()->total);
    }

    public function test_paid_in_full_beforehand(): void
    {
        $special = $this->ask(8, 920);
        $po = $this->buyIt();
        app(GrnPostingService::class)->receive($po, [['po_line_id' => $po->lines[0]->id, 'qty_received' => 2]]);
        $this->post(route('sales.orders.fulfil', $special->order_id), ['payments' => []])->assertSessionHasNoErrors();
        $this->assertSame('collected', $special->fresh()->status);
        $this->assertBooksAgree();
    }

    public function test_cancelled_with_the_money_back_or_kept(): void
    {
        $special = $this->ask();
        $this->post(route('sales.orders.cancel', $special->order_id))->assertSessionHasErrors('cancel'); // the deposit must be settled first
        $this->post(route('sales.special-orders.cancel', $special), ['give_back' => true])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, 'cancelled'], [$this->book('2320'), $this->book('1110'), $special->order->fresh()->status]);

        $second = $this->ask();
        $this->post(route('sales.special-orders.cancel', $second), ['give_back' => false])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 347.83], [$this->book('2320'), $this->book('4800')]);
        $this->assertSame(0.0, (float) StockLevel::where('part_id', $this->filter->id)->value('qty_reserved'));
        $this->assertBooksAgree();
    }

    public function test_it_needs_a_customer_and_something_missing(): void
    {
        $this->actingAs($this->owner);
        $lines = [['part_id' => $this->filter->id, 'qty' => 9]];
        $this->post(route('sales.special-orders.store'), ['customer_id' => Customer::walkIn()->id, 'lines' => $lines])->assertSessionHasErrors('special');
        $this->post(route('sales.special-orders.store'), ['customer_id' => $this->customer->id, 'lines' => [['part_id' => $this->filter->id, 'qty' => 1]]])->assertSessionHasErrors('special');
        $this->assertSame(0, SalesDocument::count());
    }
}
