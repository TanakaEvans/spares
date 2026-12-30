<?php

namespace Tests\Feature;

use App\Exceptions\CustomerTooLateException;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\BusinessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** The owner sets limits as sentences, and the program keeps to them. */
class BusinessRulesTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function rule(string $key, float $value, bool $on = true, ?Branch $branch = null): void
    {
        $this->actingAs($this->owner)->put(route('my-business.rules.update'), ['key' => $key, 'value' => $value, 'on' => $on, 'branch_id' => $branch?->id])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function sell(User $by, float $manual = 0, array $more = [])
    {
        return $this->actingAs($by)->post(route('sales.pos.store'), ['customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1, 'discount_pct' => $manual]],
            'payments' => [['method' => 'cash', 'amount' => 115]]] + $more);
    }

    public function test_the_page_shows_every_rule_and_a_branch_can_have_its_own(): void
    {
        $this->rule('low_price', 30, true, $this->south);
        $rules = app(BusinessRules::class);
        $this->assertFalse($rules->isOn('low_price', $this->north));
        $this->assertTrue($rules->isOn('low_price', $this->south));

        $this->get(route('my-business.rules', ['branch' => $this->south->id]))->assertOk()
            ->assertInertia(fn ($p) => $p->component('MyBusiness/Rules')->has('rules', count(config('business_rules')))->where('rules.1.own', true)->where('rules.1.value', 30));

        $this->put(route('my-business.rules.update'), ['key' => 'low_price', 'value' => 30, 'on' => true, 'branch_id' => $this->south->id, 'same' => true]);
        $this->assertFalse($rules->isOn('low_price', $this->south));
    }

    public function test_a_wrong_value_is_refused_and_a_cashier_cannot_change_rules(): void
    {
        $this->actingAs($this->owner)->put(route('my-business.rules.update'), ['key' => 'discount', 'value' => -5, 'on' => true])->assertSessionHasErrors('value');
        $this->actingAs($this->person('Cashier'))->put(route('my-business.rules.update'), ['key' => 'discount', 'value' => 90, 'on' => true])->assertForbidden();
    }

    public function test_a_price_below_the_lowest_needs_a_supervisor(): void
    {
        $this->rule('low_price', 160); // cost 40: not under 104, and the part sells for 100
        $cashier = $this->person('Cashier');

        $this->sell($cashier)->assertSessionHasErrors('approval');
        $this->assertSame(0, SalesDocument::count());

        $manager = $this->person('Manager', password: 'Right-one-1');
        $this->sell($cashier, more: ['supervisor_username' => $manager->username, 'supervisor_password' => 'wrong'])->assertSessionHasErrors('approval');
        $this->sell($cashier, more: ['supervisor_username' => $manager->username, 'supervisor_password' => 'Right-one-1'])->assertSessionHasNoErrors();
        $this->assertSame(1, SalesDocument::count());
    }

    public function test_a_large_cash_refund_needs_a_supervisor_and_nothing_is_saved_without(): void
    {
        $this->rule('refund', 100);
        $invoice = $this->sale($this->north, 1);
        $cashier = $this->person('Cashier');
        $body = ['mode' => 'refund_cash', 'reason' => 'Wrong part', 'lines' => [['line_id' => $invoice->lines->first()->id, 'qty' => 1, 'restock' => true]]];

        $this->actingAs($cashier)->post(route('sales.credit-notes.store', $invoice), $body)->assertSessionHasErrors('supervisor');
        $this->assertSame(0, SalesDocument::where('document_type', 'credit_note')->count());

        $manager = $this->person('Manager', password: 'Right-one-1');
        $this->post(route('sales.credit-notes.store', $invoice), $body + ['supervisor_username' => $manager->username, 'supervisor_password' => 'Right-one-1'])->assertSessionHasNoErrors();
        $this->assertSame(1, SalesDocument::where('document_type', 'credit_note')->count());
    }

    public function test_a_late_customer_cannot_buy_on_account_but_can_pay_cash(): void
    {
        $this->sale($this->north, 1, 'account')->update(['document_date' => now()->subDays(50)]); // 20 days late
        $this->rule('late_customers', 14);
        $this->sale($this->north, 1); // cash is fine
        $this->expectException(CustomerTooLateException::class);
        $this->sale($this->north, 1, 'account');
    }

    public function test_a_large_order_waits_and_is_placed_when_somebody_says_yes(): void
    {
        $this->rule('supplier_order', 500);
        $supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => 'Big Supplier', 'payment_terms_days' => 30]);
        $buyer = $this->person('Buyer');
        $order = fn (float $qty) => $this->actingAs($buyer)->post(route('purchasing.orders.store'), ['supplier_id' => $supplier->id, 'branch_id' => $this->north->id, 'order_date' => now()->toDateString(), 'as_draft' => false,
            'lines' => [['part_id' => $this->part->id, 'qty' => $qty, 'unit_cost' => 40]]])->assertSessionHasNoErrors();
        $order(2);
        $order(20);
        [$small, $large] = PurchaseOrder::orderBy('id')->get()->all();
        $this->assertSame('submitted', $small->status);
        $this->assertSame('draft', $large->status);

        // Trying again does not get past the rule.
        $this->post(route('purchasing.orders.transition', $large), ['action' => 'submit']);
        $this->assertSame('draft', $large->fresh()->status);

        $ask = ApprovalRequest::where('status', 'waiting')->sole();
        $this->post(route('my-business.approvals.decide', $ask), ['yes' => true])->assertForbidden();
        $this->actingAs($this->owner)->post(route('my-business.approvals.decide', $ask), ['yes' => true])->assertSessionHas('success');
        $this->assertSame('submitted', $large->fresh()->status);
        $this->post(route('my-business.approvals.decide', $ask), ['yes' => false])->assertSessionHas('warning'); // already answered
        $this->assertSame('submitted', $large->fresh()->status);
    }

    public function test_a_large_stock_correction_changes_nothing_until_approved(): void
    {
        $this->rule('stock_correction', 100);
        $clerk = $this->person('Inventory Clerk');
        $post = fn () => $this->actingAs($clerk)->post(route('inventory.adjustments.store'), ['branch_id' => $this->north->id, 'reason_code' => 'damage', 'lines' => [['part_id' => $this->part->id, 'direction' => 'out', 'qty' => 5]]])->assertSessionHasNoErrors();
        $onHand = fn () => (float) StockLevel::where(['part_id' => $this->part->id, 'branch_id' => $this->north->id])->value('qty_on_hand');

        $post();
        $this->assertEquals(50, $onHand());
        $this->actingAs($this->owner)->post(route('my-business.approvals.decide', ApprovalRequest::where('status', 'waiting')->sole()), ['yes' => false, 'answer' => 'Count again']);
        $this->assertEquals(50, $onHand());

        $post();
        $this->actingAs($this->owner)->post(route('my-business.approvals.decide', ApprovalRequest::where('status', 'waiting')->sole()), ['yes' => true]);
        $this->assertEquals(45, $onHand());
    }

    public function test_somebody_at_another_branch_cannot_answer(): void
    {
        $ask = app(ApprovalService::class)->ask('stock_correction', $this->north->id, 'Something', 500, $this->owner);
        $this->actingAs($this->person('Branch manager', $this->south))->post(route('my-business.approvals.decide', $ask), ['yes' => true])->assertStatus(403);
        $this->assertSame('waiting', $ask->fresh()->status);
    }
}
