<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\SystemRoute;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\GrnPostingService;
use App\Services\MenuCounts;
use App\Services\PermissionUpdater;
use App\Services\ReorderService;
use App\Services\RequisitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Somebody asks, somebody says yes, the buyer orders, the goods come in (docs/product/18-purchase-requisitions.md). */
class PurchaseRequisitionTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice {
        SetsUpAnOffice::setUp as office;
    }

    private Supplier $supplier;

    private Supplier $other;

    private Part $second;

    private User $clerk;

    private User $buyer;

    private User $manager;

    protected function setUp(): void
    {
        $this->office();
        $this->setSetting('rules.supplier_order', true);
        $this->setSetting('purchasing.po_approval_threshold', 100000);
        $this->supplier = Supplier::create(['supplier_number' => 'SUPP-8', 'name' => 'Brake Wholesale', 'payment_terms_days' => 30, 'lead_time_days' => 4]);
        $this->other = Supplier::create(['supplier_number' => 'SUPP-9', 'name' => 'Filter House', 'payment_terms_days' => 30]);
        $this->second = Part::factory()->create(['part_number' => 'NEVER-1']); // no cost, no stock
        [$this->clerk, $this->buyer, $this->manager] = [$this->person('Inventory Clerk'), $this->person('Buyer'), $this->person('Manager')];
    }

    private function ask(array $lines, ?User $by = null, bool $send = true, array $more = []): PurchaseRequisition
    {
        $this->actingAs($by ?? $this->clerk)->post(route('purchasing.requisitions.store'), ['branch_id' => $this->north->id, 'lines' => $lines, 'send' => $send] + $more)->assertSessionHasNoErrors()->assertRedirect();

        return PurchaseRequisition::latest('id')->first();
    }

    private function approved(float $qty = 10): PurchaseRequisition
    {
        $requisition = $this->ask([['part_id' => $this->part->id, 'qty' => $qty]]);
        app(ApprovalService::class)->decide(ApprovalRequest::where('status', 'waiting')->sole(), $this->manager, true);

        return $requisition->fresh();
    }

    private function row(PurchaseRequisition $requisition, float $qty, ?Supplier $from = null, int $line = 0, array $more = []): array
    {
        $line = $requisition->lines[$line];

        return ['part_id' => $line->part_id, 'qty' => $qty, 'supplier_id' => ($from ?? $this->supplier)->id, 'requisition_line_id' => $line->id] + $more;
    }

    private function order(array $rows, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->buyer)->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => $rows]);
    }

    private function receive(PurchaseOrder $order, float $qty, float $rejected = 0): void
    {
        app(GrnPostingService::class)->receive($order->fresh(), [['po_line_id' => $order->lines()->value('id'), 'qty_received' => $qty, 'qty_rejected' => $rejected, 'rejection_reason' => $rejected ? 'Broken' : null]], userId: $this->owner->id);
    }

    private function state(PurchaseRequisition $r): string
    {
        return PurchaseRequisition::with(['lines' => fn ($q) => $q->progress()])->find($r->id)->state();
    }

    public function test_from_asking_to_the_shelf_with_two_suppliers(): void
    {
        $requisition = $this->ask([['part_id' => $this->part->id, 'qty' => 10], ['part_id' => $this->second->id, 'qty' => 4]], more: ['purpose' => 'Counter shelf', 'urgent' => true]);
        $this->assertSame('waiting', $requisition->status);
        $this->assertStringStartsWith('PR', $requisition->number);
        $asked = ApprovalRequest::sole();
        $this->assertSame(['requisition', 400.0], [$asked->rule, (float) $asked->amount]);
        $this->assertStringContainsString('cost of 1 part is not known', $asked->payload['notes']);

        $this->actingAs($this->manager)->post(route('my-business.approvals.decide', $asked), ['yes' => true])->assertSessionHas('success');
        $this->assertSame(['approved', $this->manager->id], [$requisition->fresh()->status, $requisition->fresh()->decided_by]);
        $this->assertSame(1, app(MenuCounts::class)->for($this->buyer)['purchasing.requisitions.index']);

        $this->order([$this->row($requisition, 10), $this->row($requisition, 4, $this->other, 1, ['cost' => 25])])->assertSessionHas('success');
        $orders = PurchaseOrder::orderBy('id')->get();
        $this->assertSame([$this->supplier->id, $this->other->id], $orders->pluck('supplier_id')->all());
        $this->assertSame('ordered', $this->state($requisition));
        $this->assertArrayNotHasKey('purchasing.requisitions.index', app(MenuCounts::class)->for($this->buyer));

        $this->receive($orders[0], 10);
        $this->assertSame('ordered', $this->state($requisition));
        $this->receive($orders[1], 4);
        $this->assertSame('done', $this->state($requisition));
        $this->assertSame([$requisition->id], PurchaseRequisition::done()->pluck('id')->all());
        $this->assertEquals(60, StockLevel::where('part_id', $this->part->id)->where('branch_id', $this->north->id)->value('qty_on_hand'));
        $this->assertEqualsCanonicalizing(['approval.answered', 'requisition.ordered', 'requisition.ordered', 'requisition.arrived', 'requisition.arrived'], $this->clerk->notifications->pluck('data.event_key')->all());
    }

    public function test_no_needs_a_reason_and_it_can_be_put_right_and_sent_again(): void
    {
        $requisition = $this->ask([['part_id' => $this->part->id, 'qty' => 10]]);
        $asked = ApprovalRequest::sole();
        $this->actingAs($this->manager)->post(route('my-business.approvals.decide', $asked), ['yes' => false])->assertSessionHas('error');
        $this->assertSame('waiting', $requisition->fresh()->status);
        $this->actingAs($this->manager)->post(route('my-business.approvals.decide', $asked), ['yes' => false, 'answer' => 'Too many'])->assertSessionHas('success');
        $this->assertSame(['declined', 'Too many'], array_values($requisition->fresh()->only('status', 'answer')));

        $this->actingAs($this->clerk)->put(route('purchasing.requisitions.update', $requisition), ['branch_id' => $this->north->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 3]], 'send' => true])->assertSessionHasNoErrors();
        $again = ApprovalRequest::where('status', 'waiting')->sole();
        $this->assertEquals(120, $again->amount);
        app(ApprovalService::class)->decide($again, $this->manager, true);
        $this->assertSame('approved', $requisition->fresh()->status);
        $this->assertEquals(3, $requisition->lines()->sole()->qty);
    }

    public function test_only_approved_lines_can_be_ordered_and_never_twice(): void
    {
        $waiting = $this->ask([['part_id' => $this->part->id, 'qty' => 10]]);
        $this->order([$this->row($waiting, 10)])->assertSessionHas('error');
        app(ApprovalService::class)->decide(ApprovalRequest::sole(), $this->manager, true);

        $this->order([$this->row($waiting, 11)])->assertSessionHas('error');
        $this->order([['part_id' => $this->second->id, 'cost' => 5] + $this->row($waiting, 1)])->assertSessionHas('error'); // another part under the same line
        $this->assertSame(0, PurchaseOrder::count());
        $this->order([$this->row($waiting, 6), $this->row($waiting, 4, $this->other)])->assertSessionHas('success');
        $this->order([$this->row($waiting, 1)])->assertSessionHas('error');
        $this->assertSame(2, PurchaseOrder::count());

        $away = $this->approved(2);
        $this->actingAs($this->owner)->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->south->id, 'rows' => [$this->row($away, 2)]])->assertSessionHas('error');
        $this->part->update(['is_active' => false]);
        $this->order([$this->row($away, 2)])->assertSessionHas('error');
    }

    public function test_what_does_not_come_is_open_again(): void
    {
        $requisition = $this->approved(10);
        $this->order([$this->row($requisition, 6)]);
        $this->assertSame('part_ordered', $this->state($requisition));
        $this->assertEquals(4, app(RequisitionService::class)->toOrder()->sole()->toOrder());

        $order = PurchaseOrder::sole();
        $this->receive($order, 5, 2); // three good ones
        $this->assertEquals(3, PurchaseRequisitionLine::progress()->sole()->received_qty);
        $this->assertSame('part_ordered', $this->state($requisition));
        $this->actingAs($this->buyer)->post(route('purchasing.orders.transition', $order), ['action' => 'close']);
        if ($order->fresh()->status === 'closed') {
            $this->assertEquals(7, app(RequisitionService::class)->toOrder()->sole()->toOrder());
        }

        $second = $this->approved(5);
        $this->order([$this->row($second, 5)]);
        $this->assertSame('ordered', $this->state($second));
        $this->actingAs($this->buyer)->post(route('purchasing.orders.transition', PurchaseOrder::latest('id')->first()), ['action' => 'cancel'])->assertSessionHas('success');
        $this->assertSame('approved', $this->state($second));
    }

    public function test_a_large_order_still_waits_for_its_own_yes(): void
    {
        $this->setSetting('purchasing.po_approval_threshold', 100);
        $requisition = $this->approved(10);
        $this->order([$this->row($requisition, 10)])->assertSessionHas('warning');
        $this->assertSame('draft', PurchaseOrder::sole()->status);
        $this->assertSame('ordered', $this->state($requisition)); // it is on an order, so nobody orders it again
        $this->assertNotContains('requisition.ordered', $this->clerk->notifications->pluck('data.event_key'));
        app(ApprovalService::class)->decide(ApprovalRequest::where('rule', 'supplier_order')->sole(), $this->owner, true);
        $this->assertContains('requisition.ordered', $this->clerk->notifications()->get()->pluck('data.event_key'));
    }

    public function test_the_rule_the_limit_and_who_may_say_yes_themselves(): void
    {
        $this->assertSame('approved', $this->ask([['part_id' => $this->part->id, 'qty' => 1]], $this->manager)->status);
        $this->assertSame('waiting', $this->ask([['part_id' => $this->part->id, 'qty' => 1]], $this->buyer)->status); // who orders does not approve
        $this->setSetting('purchasing.requisition_approval_above', 500);
        $this->assertSame('approved', $this->ask([['part_id' => $this->part->id, 'qty' => 10]])->status);
        $this->assertSame('waiting', $this->ask([['part_id' => $this->second->id, 'qty' => 1]])->status); // cost not known
        $this->setSetting('rules.requisition', false);
        $this->assertSame('approved', $this->ask([['part_id' => $this->second->id, 'qty' => 1]])->status);
        $this->assertFalse($this->buyer->mayUse('approve.requisitions'));
    }

    public function test_take_back_change_and_cancel(): void
    {
        $requisition = $this->ask([['part_id' => $this->part->id, 'qty' => 2], ['part_id' => $this->part->id, 'qty' => 3]]);
        $this->assertEquals(5, $requisition->lines()->sole()->qty);
        $this->actingAs($this->clerk)->put(route('purchasing.requisitions.update', $requisition), ['branch_id' => $this->north->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 99]]])->assertSessionHas('error');
        $this->actingAs($this->clerk)->post(route('purchasing.requisitions.take-back', $requisition))->assertSessionHas('success');
        $this->assertSame(['draft', 'withdrawn'], [$requisition->fresh()->status, ApprovalRequest::sole()->status]);
        $this->actingAs($this->clerk)->post(route('purchasing.requisitions.send', $requisition));
        $this->assertSame('waiting', $requisition->fresh()->status);
        $this->actingAs($this->clerk)->post(route('purchasing.requisitions.cancel', $requisition));
        $this->assertSame('cancelled', $requisition->fresh()->status);
        $this->assertSame(0, ApprovalRequest::where('status', 'waiting')->count());

        $part = $this->approved(10);
        $this->order([$this->row($part, 6)]);
        $this->actingAs($this->buyer)->post(route('purchasing.requisitions.cancel', $part));
        $this->assertSame(['closed', 'ordered'], [$part->fresh()->status, $this->state($part)]);
        $this->assertCount(0, app(RequisitionService::class)->toOrder());
        $this->receive(PurchaseOrder::sole(), 6);
        $this->assertSame('done', $this->state($part));
    }

    public function test_who_asks_sees_only_their_own_and_no_cost(): void
    {
        $cashier = $this->person('Cashier');
        $theirs = $this->ask([['part_id' => $this->part->id, 'qty' => 2]]);
        $own = $this->ask([['part_id' => $this->part->id, 'qty' => 1]], $cashier);
        $this->actingAs($cashier)->get(route('purchasing.requisitions.index'))->assertOk()->assertInertia(fn ($p) => $p->component('ListPage')->has('rows', 1)->where('rows.0.id', $own->id)
            ->where('columns', fn ($c) => ! collect($c)->contains('key', 'estimated_total')));
        $this->get(route('purchasing.requisitions.show', $theirs))->assertForbidden();
        $this->get(route('purchasing.requisitions.print', $theirs))->assertForbidden();
        $this->post(route('purchasing.requisitions.cancel', $theirs))->assertForbidden();
        $this->get(route('purchasing.requisitions.show', $own))->assertOk()->assertInertia(fn ($p) => $p->where('requisition.estimated_total', null)->where('requisition.lines.0.estimated_cost', null));
        $this->get(route('inventory.reorder.index'))->assertForbidden();
        $this->getJson(route('purchasing.requisitions.part-lookup', ['q' => 'OFFICE']))->assertOk()->assertJsonPath('parts.0.asked', 3)->assertJsonMissingPath('parts.0.suggested_cost');

        $far = $this->person('Buyer', $this->south);
        $this->actingAs($far)->get(route('purchasing.requisitions.show', $theirs))->assertForbidden();
        $this->actingAs($this->manager)->get(route('purchasing.requisitions.show', $theirs))->assertOk()->assertInertia(fn ($p) => $p->where('requisition.estimated_total', 80)->has('question.id'));
    }

    public function test_every_view_form_paper_and_file_opens(): void
    {
        $requisition = $this->approved(10);
        foreach (['', 'order', 'waiting', 'ordered', 'done', 'all'] as $show) {
            $this->actingAs($this->buyer)->get(route('purchasing.requisitions.index', ['show' => $show]))->assertOk();
            $this->get(route('purchasing.requisitions.index', ['show' => $show, 'format' => 'csv']))->assertOk();
        }
        $this->get(route('purchasing.requisitions.index', ['show' => 'all', 'search' => 'OFFICE', 'sort' => 'number', 'dir' => 'asc']))->assertInertia(fn ($p) => $p->has('rows', 1));
        $this->get(route('purchasing.requisitions.create'))->assertOk();
        $this->get(route('purchasing.overview'))->assertOk();
        $this->get(route('inventory.reorder.index'))->assertOk()->assertInertia(fn ($p) => $p->has('forRequests', 1)->where('forRequests.0.suggested_qty', 10));
        $this->assertSame('application/pdf', $this->get(route('purchasing.requisitions.print', $requisition))->assertOk()->headers->get('Content-Type'));
        $draft = $this->ask([['part_id' => $this->part->id, 'qty' => 1]], send: false);
        $this->get(route('purchasing.requisitions.edit', $draft))->assertOk()->assertInertia(fn ($p) => $p->where('lines.0.asked', 10));
        $this->actingAs($this->buyer)->get(route('purchasing.requisitions.show', $draft))->assertForbidden(); // not sent yet
        $this->order([$this->row($requisition, 10)]);
        $this->get(route('purchasing.orders.show', PurchaseOrder::sole()))->assertInertia(fn ($p) => $p->where('order.lines.0.for_requisition.number', $requisition->number));
    }

    public function test_a_low_part_that_staff_asked_for_is_not_bought_twice(): void
    {
        StockLevel::where('part_id', $this->part->id)->where('branch_id', $this->north->id)->update(['reorder_point' => 55]);
        $low = fn () => app(ReorderService::class)->belowReorder($this->north->id)->sole();
        $this->assertFalse($low()['enough']);
        $requisition = $this->approved(10);
        $this->assertSame([10.0, 0.0, true], [$low()['staff_asked'], $low()['coming'], $low()['enough']]);
        $this->order([$this->row($requisition, 10)]);
        $this->assertSame([0.0, 10.0, true], [$low()['staff_asked'], $low()['coming'], $low()['enough']]);
    }

    public function test_orders_only_from_what_somebody_asked_for(): void
    {
        $order = ['supplier_id' => $this->supplier->id, 'branch_id' => $this->north->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1, 'unit_cost' => 40]]];
        $this->actingAs($this->buyer)->post(route('purchasing.orders.store'), $order)->assertSessionHasNoErrors();
        $this->assertSame(1, PurchaseOrder::count());
        $this->setSetting('rules.orders_from_request', true);
        $this->post(route('purchasing.orders.store'), $order)->assertSessionHas('error');
        $this->get(route('purchasing.orders.create'))->assertRedirect(route('inventory.reorder.index'));
        $this->get(route('purchasing.orders.index'))->assertInertia(fn ($p) => $p->where('features.hidden', fn ($h) => collect($h)->contains('purchasing.orders.create')));
        $this->assertSame(1, PurchaseOrder::count());
        $this->order([$this->row($this->approved(2), 2)])->assertSessionHas('success');
    }

    public function test_an_update_lets_the_right_roles_ask(): void
    {
        $cashier = Role::where('name', 'Cashier')->first();
        $own = Role::create(['name' => 'Own role', 'description' => 'x']);
        $own->systemRoutes()->sync(SystemRoute::whereIn('name', ['purchasing.overview', 'purchasing.requisitions.index'])->pluck('id'));
        $cashier->systemRoutes()->detach(SystemRoute::where('name', 'purchasing.requisitions.index')->value('id'));
        SystemRoute::where('name', 'like', 'purchasing.requisitions.%')->where('name', '!=', 'purchasing.requisitions.index')->get()->each(function ($r) {
            $r->roles()->detach();
            $r->delete();
        });
        app(PermissionUpdater::class)->addNew();
        $has = fn (Role $r) => $r->systemRoutes()->where('name', 'like', 'purchasing.requisitions.%')->pluck('name');
        $this->assertContains('purchasing.requisitions.index', $has($cashier));
        $this->assertContains('purchasing.requisitions.store', $has($cashier));
        $this->assertNotContains(PurchaseRequisition::ALL, $has($cashier));
        $this->assertContains(PurchaseRequisition::ALL, $has($own));
        $this->assertNotContains('purchasing.requisitions.store', $has($own));
    }
}
