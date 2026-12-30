<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Services\ApprovalService;
use App\Services\GlPostingService;
use App\Services\GrnPostingService;
use App\Services\HeadOffice;
use App\Services\LabelService;
use App\Services\ReorderService;
use App\Services\StockMovementService;
use App\Services\SupplierInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** The seven faults found by the front-end test of 2026-12-23. */
class BuyingFaultsTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice {
        SetsUpAnOffice::setUp as office;
    }

    private Supplier $supplier;

    protected function setUp(): void
    {
        $this->office();
        $this->setSetting('rules.supplier_order', true);
        $this->setSetting('purchasing.po_approval_threshold', 500);
        $this->supplier = Supplier::create(['supplier_number' => 'SUPP-9', 'name' => 'Brake Wholesale', 'payment_terms_days' => 30, 'lead_time_days' => 4]);
    }

    private function row(float $qty): array
    {
        return ['part_id' => $this->part->id, 'qty' => $qty, 'supplier_id' => $this->supplier->id];
    }

    private function onHand(): float
    {
        return (float) StockLevel::where('part_id', $this->part->id)->where('branch_id', $this->north->id)->value('qty_on_hand');
    }

    private function books(string $account): float
    {
        return app(GlPostingService::class)->accountBalance($account);
    }

    public function test_what_to_order_asks_the_same_approval_as_an_order_typed_in(): void
    {
        $buyer = $this->person('Buyer');
        $this->actingAs($buyer)->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => [$this->row(20)]])->assertSessionHas('warning'); // 20 × 40 = 800

        $order = PurchaseOrder::sole();
        $this->assertSame('draft', $order->status);
        $this->assertFalse($order->isReceivable());
        $asked = ApprovalRequest::sole();
        $this->assertSame(['supplier_order', 'waiting', 800.0], [$asked->rule, $asked->status, (float) $asked->amount]);

        app(ApprovalService::class)->decide($asked, $this->owner, true);
        $this->assertSame('submitted', $order->fresh()->status);
    }

    public function test_a_small_order_is_placed_at_once_with_an_expected_day(): void
    {
        $this->actingAs($this->person('Buyer'))->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => [$this->row(5)]])->assertSessionHas('success');

        $order = PurchaseOrder::sole();
        $this->assertSame('submitted', $order->status);
        $this->assertSame(now()->addDays(4)->toDateString(), $order->expected_date->toDateString());
        $this->assertSame(0, ApprovalRequest::count());
    }

    public function test_order_for_all_branches_asks_approval_too(): void
    {
        $this->actingAs($this->person('Buyer'));
        $made = app(HeadOffice::class)->order([$this->row(20) + ['branch_id' => $this->north->id], $this->row(2) + ['branch_id' => $this->south->id]], auth()->id());

        $this->assertSame(['draft', 'submitted'], $made->sortBy('branch_id')->pluck('status')->values()->all());
        $this->assertSame(1, ApprovalRequest::where('status', 'waiting')->count());
    }

    public function test_the_order_page_is_told_that_it_waits(): void
    {
        $buyer = $this->person('Buyer');
        $order = app(ReorderService::class)->createOrders($this->north->id, [$this->row(20)], $buyer->id)->first();

        $this->actingAs($buyer)->get(route('purchasing.orders.show', $order))->assertInertia(fn ($page) => $page->where('order.approval.status', 'waiting')->where('order.status', 'draft'));
        $this->assertStringContainsString('const { approval } = order;', file_get_contents(resource_path('js/Pages/Purchasing/Orders/Show.jsx')));
    }

    public function test_rejected_goods_are_no_stock_no_debt_and_still_to_come(): void
    {
        $order = app(ReorderService::class)->createOrders($this->north->id, [$this->row(10)], $this->owner->id)->first();
        $line = $order->lines->first();
        [$stock, $owed] = [$this->books('1310'), $this->books('2120')];
        $grn = app(GrnPostingService::class)->receive($order, [['po_line_id' => $line->id, 'qty_received' => 10, 'qty_rejected' => 1, 'rejection_reason' => 'cracked']], userId: $this->owner->id);

        $this->assertSame(59.0, $this->onHand());
        $this->assertSame(360.0, round($this->books('1310') - $stock, 2));
        $this->assertSame(360.0, round(abs($this->books('2120') - $owed), 2));
        $this->assertSame(360.0, $grn->acceptedValue());
        $this->assertSame([9.0, 'partial'], [(float) $line->fresh()->qty_received, $order->fresh()->status]);
        $this->assertSame(9, app(LabelService::class)->forGrn($grn, $this->north)[0]['qty']);
        $this->assertSame('posted', app(SupplierInvoiceService::class)->capture($grn, 'INV-1', now()->toDateString(), 360, 54)->status);
        $this->actingAs($this->owner)->get(route('purchasing.grns.show', $grn))->assertInertia(fn ($page) => $page->where('grn.lines.0.qty_accepted', 9)->where('grn.lines.0.line_total', 360));
    }

    public function test_more_rejected_than_arrived_is_refused(): void
    {
        $order = app(ReorderService::class)->createOrders($this->north->id, [$this->row(10)], $this->owner->id)->first();
        $this->actingAs($this->owner)->post(route('purchasing.grns.store', $order), ['lines' => [['po_line_id' => $order->lines->first()->id, 'qty_received' => 1, 'qty_rejected' => 2, 'rejection_reason' => 'cracked']]])->assertSessionHasErrors('lines');
        $this->assertSame(50.0, $this->onHand());
    }

    public function test_stock_we_already_had_is_not_profit(): void
    {
        [$lost, $own] = [$this->books('5300'), $this->books('3300')];
        $send = fn (array $line) => $this->actingAs($this->owner)->post(route('inventory.adjustments.store'), ['branch_id' => $this->north->id, 'reason_code' => 'opening', 'lines' => [['part_id' => $this->part->id] + $line]]);

        $send(['direction' => 'in', 'qty' => 3, 'unit_cost' => 40])->assertSessionHasNoErrors();
        $this->assertSame(53.0, $this->onHand());
        $this->assertSame($lost, $this->books('5300'));
        $this->assertSame(120.0, round(abs($this->books('3300') - $own), 2));

        $send(['direction' => 'out', 'qty' => 1])->assertSessionHasErrors('lines');
        $send(['direction' => 'in', 'qty' => 1, 'unit_cost' => 0])->assertSessionHasErrors('lines');
        $this->assertSame(1, StockAdjustment::count());
    }

    public function test_taking_out_too_many_is_a_message(): void
    {
        $this->actingAs($this->owner)->post(route('inventory.adjustments.store'), ['branch_id' => $this->north->id, 'reason_code' => 'damage', 'lines' => [['part_id' => $this->part->id, 'direction' => 'out', 'qty' => 60]]])
            ->assertSessionHasErrors(['lines' => 'OFFICE-1: Not enough stock — 60.00 requested but only 50.00 available at this branch.']);
        $this->assertSame([50.0, 0], [$this->onHand(), StockAdjustment::count()]);
    }

    public function test_sending_back_more_than_there_is_is_a_message_too(): void
    {
        $return = app(StockMovementService::class)->createSupplierReturn($this->supplier->id, $this->north->id, 'damaged', [['part_id' => $this->part->id, 'qty' => 60, 'condition' => 'damaged']]);
        $this->actingAs($this->owner)->from(route('purchasing.returns.show', $return))->post(route('purchasing.returns.ship', $return), ['supplier_rma' => 'R1'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('draft', $return->fresh()->status);
    }

    public function test_vat_in_a_supplier_credit_is_no_longer_claimed(): void
    {
        $moves = app(StockMovementService::class);
        $return = $moves->createSupplierReturn($this->supplier->id, $this->north->id, 'damaged', [['part_id' => $this->part->id, 'qty' => 2, 'condition' => 'damaged']]);
        $moves->shipSupplierReturn($return, 'R1');
        [$vat, $stock, $lost, $owed] = array_map($this->books(...), ['2220', '1310', '5300', '2110']);
        $credit = fn (array $data) => $this->actingAs($this->owner)->post(route('purchasing.returns.credit', $return), ['credit_note_ref' => 'CN-1', 'credit_total' => 92] + $data);

        $credit([])->assertSessionHasErrors('credit_vat');
        $credit(['credit_vat' => 92])->assertSessionHasErrors('credit_vat');
        $credit(['credit_vat' => 12])->assertSessionHasNoErrors();

        $this->assertSame([12.0, 80.0, 0.0, 92.0], [round(abs($this->books('2220') - $vat), 2), round($stock - $this->books('1310'), 2), round($this->books('5300') - $lost, 2), round(abs($this->books('2110') - $owed), 2)]);
        $this->assertSame([12.0, 'credited'], [(float) $return->fresh()->credit_vat, $return->fresh()->status]);
    }
}
