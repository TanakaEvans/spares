<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\ApprovalStandIn;
use App\Models\ApprovalStep;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Who says yes, in which order, and who stands in (10.15). */
class ApprovalStepsTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice {
        SetsUpAnOffice::setUp as office;
    }

    private User $buyer;

    private User $manager;

    private User $director;

    protected function setUp(): void
    {
        $this->office();
        $this->setSetting('rules.supplier_order', true);
        $this->setSetting('purchasing.po_approval_threshold', 500);
        $this->buyer = $this->person('Buyer');
        $this->manager = $this->person('Manager', password: 'Right-one-1');
        $this->director = $this->person('Manager', password: 'Right-one-1');
    }

    private function step(string $rule, float $above, User|Role $who, ?int $branch = null): void
    {
        $this->actingAs($this->owner)->post(route('my-business.rules.steps.store'), ['rule' => $rule, 'above' => $above, 'branch_id' => $branch, 'who' => ($who instanceof Role ? 'r' : 'u').$who->id])->assertSessionHasNoErrors();
    }

    private function order(float $qty, ?User $by = null): PurchaseOrder
    {
        $supplier = Supplier::firstOrCreate(['supplier_number' => 'S-1'], ['name' => 'Big Supplier', 'payment_terms_days' => 30]);
        $this->actingAs($by ?? $this->buyer)->post(route('purchasing.orders.store'), ['supplier_id' => $supplier->id, 'branch_id' => $this->north->id, 'order_date' => now()->toDateString(), 'as_draft' => false,
            'lines' => [['part_id' => $this->part->id, 'qty' => $qty, 'unit_cost' => 40]]])->assertSessionHasNoErrors();

        return PurchaseOrder::latest('id')->first();
    }

    private function answer(User $by, bool $yes = true)
    {
        return $this->actingAs($by)->post(route('my-business.approvals.decide', ApprovalRequest::latest('id')->first()), ['yes' => $yes]);
    }

    public function test_two_people_one_after_the_other(): void
    {
        $this->step('supplier_order', 500, $this->manager);
        $this->step('supplier_order', 2000, $this->director);

        $small = $this->order(20); // about 920
        $this->answer($this->director)->assertForbidden();
        $this->answer($this->manager)->assertSessionHas('success');
        $this->assertSame('submitted', $small->fresh()->status);

        $large = $this->order(100);
        $this->answer($this->director)->assertForbidden(); // not yet
        $this->answer($this->manager);
        $this->assertSame('draft', $large->fresh()->status);
        $this->answer($this->manager)->assertForbidden(); // one person, one yes
        $this->actingAs($this->director)->get(route('my-business.approvals.index'))->assertOk()->assertInertia(fn ($p) => $p->component('MyBusiness/Approvals')->has('waiting', 1)->has('waiting.0.answers', 1));
        $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->has('approvals', 1));
        $this->answer($this->director);
        $this->assertSame('submitted', $large->fresh()->status);
        $this->get(route('my-business.approvals.index', ['show' => 'answered']))->assertOk()->assertInertia(fn ($p) => $p->has('rows.data', 2)->has('rows.data.0.answers', 2));
    }

    public function test_a_no_at_the_first_step_ends_it_and_steps_are_kept_as_they_were(): void
    {
        $this->step('supplier_order', 500, $this->manager);
        $this->step('supplier_order', 2000, $this->director);
        $order = $this->order(100);
        ApprovalStep::query()->delete(); // changed after it was asked
        $this->answer($this->director)->assertForbidden();
        $this->answer($this->manager, false);
        $this->assertSame(['draft', 'declined'], [$order->fresh()->status, ApprovalRequest::first()->status]);
    }

    public function test_who_is_the_last_step_needs_nobody_and_a_lower_one_does(): void
    {
        $this->step('supplier_order', 500, $this->manager);
        $this->step('supplier_order', 2000, $this->director);
        $this->assertSame('submitted', $this->order(100, $this->director)->status);
        $order = $this->order(100, $this->manager); // their own step is done, the director is asked
        $this->assertSame('draft', $order->status);
        $this->answer($this->director);
        $this->assertSame('submitted', $order->fresh()->status);

        $this->setSetting('approvals.own_work', false);
        $own = $this->order(100, $this->director);
        $this->assertSame('draft', $own->status);
        $this->answer($this->manager);
        $this->answer($this->director)->assertForbidden(); // their own work
        $this->answer($this->owner)->assertSessionHas('success'); // nobody else is that step, so anybody who may approve
        $this->assertSame('submitted', $own->fresh()->status);
    }

    public function test_a_branch_has_its_own_steps_and_a_step_of_nobody_does_not_block(): void
    {
        $this->step('supplier_order', 500, $this->director);
        $this->step('supplier_order', 500, $this->manager, $this->north->id);
        $order = $this->order(20);
        $this->answer($this->director)->assertForbidden();
        $this->manager->update(['status' => 'inactive']);
        $this->answer($this->director)->assertSessionHas('success');
        $this->assertSame('submitted', $order->fresh()->status);

        $this->post(route('my-business.rules.steps.store'), ['rule' => 'expense', 'above' => 1, 'who' => 'u'.$this->owner->id])->assertForbidden();
        $this->actingAs($this->owner)->post(route('my-business.rules.steps.store'), ['rule' => 'expense', 'above' => 1, 'who' => 'u'.$this->buyer->id])->assertSessionHasErrors('who');
    }

    public function test_somebody_stands_in(): void
    {
        $this->step('supplier_order', 500, $this->director);
        $this->actingAs($this->manager)->post(route('my-business.approvals.away'), ['user_id' => $this->director->id, 'stand_in_id' => $this->manager->id, 'from_day' => today()->toDateString(), 'to_day' => today()->addDay()->toDateString()])->assertSessionHasErrors('user_id');
        $this->actingAs($this->director)->post(route('my-business.approvals.away'), ['user_id' => $this->director->id, 'stand_in_id' => $this->manager->id, 'from_day' => today()->addDay()->toDateString(), 'to_day' => today()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $order = $this->order(20);
        $this->answer($this->manager)->assertForbidden(); // from tomorrow
        $this->travel(1)->days();
        $this->answer($this->manager)->assertSessionHas('success');
        $this->assertSame('submitted', $order->fresh()->status);
        $this->assertSame([$this->manager->id, $this->director->id], [ApprovalRequest::first()->answers->first()->user_id, ApprovalRequest::first()->answers->first()->for_user_id]);

        $own = $this->order(20, $this->manager); // standing in is not for your own work
        $this->answer($this->manager)->assertForbidden();
        $this->assertSame('draft', $own->fresh()->status);
        $this->actingAs($this->buyer)->delete(route('my-business.approvals.back', ApprovalStandIn::first()))->assertForbidden();
        $this->actingAs($this->owner)->delete(route('my-business.approvals.back', ApprovalStandIn::first()))->assertSessionHas('success');
    }

    public function test_an_order_changed_after_it_was_asked_is_refused(): void
    {
        $order = $this->order(20);
        $order->update(['total' => 99999]);
        $this->answer($this->owner)->assertSessionHas('error');
        $this->assertSame(['draft', 'waiting', 0], [$order->fresh()->status, ApprovalRequest::first()->status, ApprovalRequest::first()->answers()->count()]);
    }

    public function test_an_expense_is_written_only_after_the_yes(): void
    {
        $this->setSetting('rules.expense', true);
        $this->setSetting('money.expense_approval_over', 100);
        $clerk = $this->person('Accountant');
        $clerk->roles->first()->systemRoutes()->detach($clerk->roles->first()->systemRoutes()->where('route_name', 'approve.expenses')->pluck('system_routes.id'));
        $data = ['branch_id' => $this->north->id, 'gl_account_id' => GlAccount::expenseKinds()->first()->id, 'total' => 5000, 'paid_from' => 'later', 'payee' => 'The landlord', 'expense_date' => today()->toDateString(), 'ask' => true, 'approver_password' => 'secret'];
        $this->actingAs($clerk)->post(route('finance.expenses.store'), ['paid_from' => 'till'] + $data)->assertSessionHasErrors('approver');
        $this->post(route('finance.expenses.store'), $data)->assertSessionHas('warning');
        $this->assertSame(0, Expense::count());
        $this->assertStringNotContainsString('secret', json_encode(ApprovalRequest::first()->payload));
        $this->answer($this->owner)->assertSessionHas('success');
        $this->assertSame([$clerk->id, $this->owner->id], [Expense::sole()->created_by, Expense::sole()->approved_by]);
        $this->assertSame(Expense::class, ApprovalRequest::first()->subject_type);
    }

    public function test_a_high_credit_limit_waits_and_the_rest_is_saved(): void
    {
        $this->setSetting('rules.credit_limit', true);
        $clerk = $this->person('Cashier');
        $clerk->roles->first()->systemRoutes()->syncWithoutDetaching(\App\Models\SystemRoute::whereIn('route_name', ['customers.update', 'customers.show'])->pluck('id'));
        $body = fn (float $limit, string $phone) => ['type' => 'business', 'name' => $this->customer->name, 'phone' => $phone, 'payment_terms_days' => 30, 'credit_limit' => $limit];
        $this->customer->update(['credit_limit' => 1000]);
        $this->actingAs($clerk)->patch(route('customers.update', $this->customer), $body(9000, '1'))->assertSessionHas('success');
        $this->patch(route('customers.update', $this->customer), $body(50000, '2'))->assertSessionHas('warning');
        $this->assertSame([9000.0, '2'], [(float) $this->customer->fresh()->credit_limit, $this->customer->fresh()->phone]);
        $this->get(route('customers.show', $this->customer))->assertInertia(fn ($p) => $p->where('customer.limit_asked', 50000));
        $this->answer($this->owner);
        $this->assertSame(50000.0, (float) $this->customer->fresh()->credit_limit);
    }

    public function test_a_login_on_the_spot_follows_the_steps_and_is_in_the_record(): void
    {
        $this->setSetting('sales.max_discount_without_approval', 5);
        $this->step('discount', 20, $this->director);
        $sell = fn (float $discount, User $with) => $this->actingAs($this->person('Cashier'))->post(route('sales.pos.store'), ['customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1, 'discount_pct' => $discount]],
            'payments' => [['method' => 'cash', 'amount' => round(115 * (1 - $discount / 100), 2)]], 'supervisor_username' => $with->username, 'supervisor_password' => 'Right-one-1']);
        $sell(10, $this->manager)->assertSessionHasNoErrors();
        $sell(30, $this->manager)->assertSessionHasErrors('discount');
        $sell(30, $this->director)->assertSessionHasNoErrors();
        $this->assertSame(2, SalesDocument::count());
        $this->assertEquals([10, 30], ApprovalRequest::where('kind', 'sign_in')->orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertSame([], app(\App\Services\ApprovalList::class)->waitingFor($this->owner));
    }

    public function test_who_does_not_answer_is_asked_again(): void
    {
        $this->order(20);
        $before = $this->manager->notifications()->count();
        $this->artisan('approvals:remind')->assertSuccessful();
        $this->assertSame($before, $this->manager->notifications()->count());
        $this->travel(25)->hours();
        $this->artisan('approvals:remind');
        $this->artisan('approvals:remind');
        $this->assertSame($before + 1, $this->manager->notifications()->count());
    }

    public function test_the_rules_page_has_the_steps(): void
    {
        $this->step('expense', 10, Role::where('name', 'Manager')->first());
        $this->get(route('my-business.rules'))->assertOk()->assertInertia(fn ($p) => $p->where('rules', fn ($r) => count(collect($r)->firstWhere('key', 'expense')['steps']) === 1 && collect($r)->firstWhere('key', 'over_receipt')['steps'] === null));
        $this->put(route('my-business.rules.update'), ['key' => 'own_work', 'on' => false])->assertSessionHasNoErrors();
        $this->put(route('my-business.rules.update'), ['key' => 'discount', 'on' => true])->assertSessionHasErrors('value');
        $this->delete(route('my-business.rules.steps.destroy', ApprovalStep::first()))->assertSessionHas('success');
    }
}
