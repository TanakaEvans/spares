<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\GoodsReceivedNote;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\Health\HealthCheckRunner;
use App\Services\OpeningBalanceService;
use App\Services\ReportService;
use App\Services\SalesQuoteService;
use App\Services\StockLedgerService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemRouteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The steps staff take, done the short way (tasks 11 §8.10): place an order,
 * receive it with its invoice, sell a quote, run a job, add a customer or car
 * without leaving the screen.
 */
class ShortFlowsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Supplier $supplier;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        (new ChartOfAccountsSeeder)->run();
        (new FinancialPeriodSeeder)->run();
        (new NumberSequenceSeeder)->run();
        foreach (['Cashier', 'Manager', 'Buyer', 'Workshop', 'Inventory Clerk'] as $name) {
            Role::create(['name' => $name, 'description' => $name]);
        }
        (new SystemRouteSeeder)->run();
        (new RolePermissionSeeder)->run();

        $this->branch = Branch::factory()->create(['is_main_branch' => true, 'status' => 'active']);
        $this->supplier = Supplier::create(['supplier_number' => 'SUPP-1', 'name' => 'GUD', 'payment_terms_days' => 30]);
        $this->part = Part::factory()->create(['part_number' => 'Z762']);
        app(StockLedgerService::class)->post($this->part->id, $this->branch, 'OPENING_BALANCE', 10, 50, 'Test', 1);
        app(OpeningBalanceService::class)->postOpeningInventory();
        $retail = PriceList::create(['name' => 'Retail', 'type' => 'retail', 'is_default' => true]);
        PriceListItem::create(['price_list_id' => $retail->id, 'part_id' => $this->part->id, 'price' => 100]);
    }

    /** However short the path, stock and the books must still agree afterwards. */
    protected function assertPostConditions(): void
    {
        $checks = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1);
        $this->assertCount(16, $checks);
        $this->assertSame([], $checks->where('status', 'fail')->map(fn ($r) => $r['key'].': '.$r['message'])->values()->all());
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create([
            'username' => strtolower(str_replace(' ', '', $role)), 'status' => 'active',
            'password' => Hash::make('secret-pass'), 'password_changed_at' => now(),
        ]);
        $user->roles()->attach(Role::where('name', $role)->value('id'));

        return $user->fresh();
    }

    private function order(float $qty = 10): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-1', 'supplier_id' => $this->supplier->id, 'branch_id' => $this->branch->id,
            'status' => 'submitted', 'order_date' => now()->toDateString(), 'subtotal' => $qty * 50, 'total' => $qty * 50,
        ]);
        $po->lines()->create(['part_id' => $this->part->id, 'description' => 'Oil filter', 'qty_ordered' => $qty, 'unit_cost' => 50, 'line_total' => $qty * 50]);

        return $po;
    }

    private function onHand(): float
    {
        return (float) StockLevel::where('part_id', $this->part->id)->where('branch_id', $this->branch->id)->value('qty_on_hand');
    }

    private function receive(PurchaseOrder $po, float $qty, array $extra = []): array
    {
        return ['lines' => [['po_line_id' => $po->lines()->value('id'), 'qty_received' => $qty]]] + $extra;
    }

    public function test_an_order_is_placed_in_one_step_or_saved_for_later(): void
    {
        $body = [
            'supplier_id' => $this->supplier->id, 'branch_id' => $this->branch->id,
            'lines' => [['part_id' => $this->part->id, 'qty' => 5, 'unit_cost' => 50]],
        ];
        $buyer = $this->staff('Buyer');

        $this->actingAs($buyer)->post(route('purchasing.orders.store'), $body + ['as_draft' => false])->assertSessionHasNoErrors();
        $this->assertTrue(PurchaseOrder::latest('id')->first()->isReceivable());

        $this->actingAs($buyer)->post(route('purchasing.orders.store'), $body + ['as_draft' => true]);
        $this->assertSame('draft', PurchaseOrder::latest('id')->first()->status);
    }

    public function test_goods_and_their_invoice_are_saved_together(): void
    {
        $po = $this->order();
        $this->actingAs($this->staff('Buyer'))->post(route('purchasing.grns.store', $po), $this->receive($po, 10, [
            'invoice' => ['supplier_ref' => 'INV-9', 'invoice_date' => now()->toDateString(), 'subtotal' => 500, 'vat_amount' => 75],
        ]))->assertRedirect(route('purchasing.grns.show', GoodsReceivedNote::first()));

        $this->assertSame(20.0, $this->onHand());
        $this->assertSame('posted', SupplierInvoice::where('supplier_ref', 'INV-9')->value('status'));
    }

    public function test_an_invoice_that_does_not_match_still_lets_the_goods_in(): void
    {
        $po = $this->order();
        $this->actingAs($this->staff('Buyer'))->post(route('purchasing.grns.store', $po), $this->receive($po, 10, [
            'invoice' => ['supplier_ref' => 'INV-9', 'invoice_date' => now()->toDateString(), 'subtotal' => 900, 'vat_amount' => 135],
        ]))->assertSessionHas('warning');

        $this->assertSame(20.0, $this->onHand());
        $this->assertSame('disputed', SupplierInvoice::value('status'));
    }

    public function test_a_clerk_who_may_not_enter_invoices_cannot_slip_one_in(): void
    {
        $po = $this->order();
        $this->actingAs($this->staff('Inventory Clerk'))->post(route('purchasing.grns.store', $po), $this->receive($po, 10, [
            'invoice' => ['supplier_ref' => 'INV-9', 'invoice_date' => now()->toDateString(), 'subtotal' => 500, 'vat_amount' => 75],
        ]))->assertForbidden();
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_extra_goods_need_a_supervisors_own_login(): void
    {
        $po = $this->order();
        $clerk = $this->staff('Inventory Clerk');
        $this->staff('Manager');
        $send = fn (array $extra) => $this->actingAs($clerk)->from('/')->post(route('purchasing.grns.store', $po), $this->receive($po, 15, $extra));

        $send([])->assertSessionHasErrors('lines');
        $send(['over_receipt_approved' => true])->assertSessionHasErrors('supervisor');
        $send(['over_receipt_approved' => true, 'supervisor_username' => 'inventoryclerk', 'supervisor_password' => 'secret-pass'])->assertSessionHasErrors('supervisor');
        $send(['over_receipt_approved' => true, 'supervisor_username' => 'manager', 'supervisor_password' => 'wrong'])->assertSessionHasErrors('supervisor');
        $this->assertSame(10.0, $this->onHand());

        $send(['over_receipt_approved' => true, 'supervisor_username' => 'manager', 'supervisor_password' => 'secret-pass'])->assertSessionHasNoErrors();
        $this->assertSame(25.0, $this->onHand());
        $this->assertTrue(AuditLog::where('action', 'purchasing.over_receipt')->exists());
    }

    public function test_what_to_order_places_the_order(): void
    {
        $this->actingAs($this->staff('Buyer'))->post(route('inventory.reorder.create-pos'), [
            'branch_id' => $this->branch->id,
            'rows' => [['part_id' => $this->part->id, 'qty' => 5, 'supplier_id' => $this->supplier->id]],
        ])->assertRedirect(route('purchasing.orders.show', PurchaseOrder::first()));

        $this->assertTrue(PurchaseOrder::first()->isReceivable());
    }

    private function quote(): SalesDocument
    {
        $customer = Customer::create(['customer_number' => 'C-1', 'type' => 'individual', 'name' => 'Lerato', 'payment_terms_days' => 0, 'credit_limit' => 0]);

        return app(SalesQuoteService::class)->createQuote($customer, $this->branch->id, [['part_id' => $this->part->id, 'qty' => 2]]);
    }

    public function test_a_quote_is_paid_in_one_step(): void
    {
        $quote = $this->quote();
        $this->actingAs($this->staff('Cashier'))->post(route('sales.quotes.convert', $quote), [
            'payments' => [['method' => 'cash', 'amount' => 230, 'tendered' => 250]],
        ])->assertSessionHasNoErrors();

        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $this->assertEqualsWithDelta(230, (float) $invoice->total_incl, 0.001);
        $this->assertSame('converted', $quote->fresh()->status);
        $this->assertSame(8.0, $this->onHand());
        $this->assertSame(0.0, (float) StockLevel::where('part_id', $this->part->id)->value('qty_reserved'));
    }

    public function test_a_failed_payment_leaves_the_quote_open(): void
    {
        $quote = $this->quote();
        $this->actingAs($this->staff('Cashier'))->from('/')->post(route('sales.quotes.convert', $quote), [
            'payments' => [['method' => 'account', 'amount' => 230]], // no credit limit
        ])->assertSessionHasErrors('sell');

        $this->assertSame('open', $quote->fresh()->status);
        $this->assertSame(0, SalesDocument::whereIn('document_type', ['order', 'invoice'])->count());
        $this->assertSame(10.0, $this->onHand());
    }

    public function test_customer_and_car_can_be_added_without_leaving_the_screen(): void
    {
        $user = $this->staff('Workshop');
        $customer = $this->actingAs($user)->postJson(route('customers.store'), [
            'type' => 'individual', 'name' => 'Thabo', 'phone' => '0761234567', 'payment_terms_days' => 0, 'credit_limit' => 0,
        ])->assertCreated()->assertJsonPath('customer.name', 'Thabo')->assertJsonPath('customer.is_walk_in', false)->json('customer.id');

        $car = ['registration' => 'ABC 123 L', 'customer_id' => $customer];
        $this->actingAs($user)->postJson(route('workshop.vehicles.store'), $car)->assertCreated()->assertJsonPath('vehicle.customer', 'Thabo');
        $this->actingAs($user)->postJson(route('workshop.vehicles.store'), $car)->assertStatus(422)->assertJsonValidationErrors('registration');

        // The ordinary form still goes to the new customer's page.
        $this->actingAs($user)->post(route('customers.store'), ['type' => 'individual', 'name' => 'Sipho', 'payment_terms_days' => 0, 'credit_limit' => 0])
            ->assertRedirect(route('customers.show', Customer::latest('id')->first()));
    }

    public function test_a_job_runs_from_start_to_invoice(): void
    {
        $user = $this->staff('Workshop');
        $customer = Customer::create(['customer_number' => 'C-2', 'type' => 'individual', 'name' => 'Thabo', 'payment_terms_days' => 0, 'credit_limit' => 0]);
        $car = CustomerVehicle::create(['customer_id' => $customer->id, 'registration' => 'ABC 123 L', 'is_active' => true]);

        // A car chosen elsewhere arrives with its owner.
        $this->actingAs($user)->get(route('workshop.jobs.create', ['vehicle_id' => $car->id]))
            ->assertInertia(fn (Assert $p) => $p->where('vehicle.customer_id', $customer->id));

        $this->actingAs($user)->post(route('workshop.jobs.store'), ['branch_id' => $this->branch->id, 'vehicle_id' => $car->id]);
        $job = JobCard::firstOrFail();
        $this->assertSame($customer->id, $job->customer_id);

        $move = fn (string $to) => $this->actingAs($user)->post(route('workshop.jobs.transition', $job), ['status' => $to])->assertSessionHasNoErrors();
        $move('in_progress');

        // Added = taken from stock; too many = kept as "not taken yet".
        $add = fn (float $qty) => $this->actingAs($user)->post(route('workshop.jobs.parts.store', $job), ['part_id' => $this->part->id, 'qty' => $qty, 'unit_price' => 100]);
        $add(2)->assertSessionHas('success');
        $this->assertSame(8.0, $this->onHand());
        $add(50)->assertSessionHas('warning');
        $this->assertSame(8.0, $this->onHand());
        $this->assertSame(['issued', 'requested'], $job->parts()->orderBy('id')->pluck('status')->all());

        // What was asked for must be taken or crossed out before the job is finished.
        $this->actingAs($user)->post(route('workshop.jobs.transition', $job), ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->actingAs($user)->post(route('workshop.jobs.parts.not-needed', $job->parts()->where('status', 'requested')->firstOrFail()))->assertSessionHasNoErrors();
        $move('completed');

        // The amount on the screen is the amount the invoice accepts: only parts taken are charged.
        $this->actingAs($user)->get(route('workshop.jobs.show', $job))
            ->assertInertia(fn (Assert $p) => $p->where('job.invoice_total', fn ($v) => abs($v - 230) < 0.001));
        $this->actingAs($user)->post(route('workshop.jobs.invoice', $job), ['payments' => [['method' => 'cash', 'amount' => 230, 'tendered' => 230]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('invoiced', $job->fresh()->status);
    }

    public function test_a_job_without_a_car_cannot_start(): void
    {
        $user = $this->staff('Workshop');
        $this->actingAs($user)->post(route('workshop.jobs.store'), ['branch_id' => $this->branch->id]);
        $job = JobCard::firstOrFail();
        $this->actingAs($user)->from('/')->post(route('workshop.jobs.transition', $job), ['status' => 'in_progress'])->assertSessionHasErrors('status');
        $this->assertSame('open', $job->fresh()->status);
    }

    public function test_stock_is_sent_to_another_branch_in_one_step(): void
    {
        $other = Branch::factory()->create(['status' => 'active']);
        $send = fn (float $qty) => $this->actingAs($this->app['auth']->user() ?? $this->staff('Inventory Clerk'))->from('/')->post(route('inventory.transfers.store'), [
            'from_branch_id' => $this->branch->id, 'to_branch_id' => $other->id, 'send_now' => true,
            'lines' => [['part_id' => $this->part->id, 'qty' => $qty]],
        ]);

        $send(50)->assertSessionHasErrors('lines'); // more than we have: nothing is saved
        $this->assertSame(0, StockTransfer::count());

        $send(4)->assertSessionHasNoErrors();
        $this->assertSame('dispatched', StockTransfer::value('status'));
        $this->assertSame(6.0, $this->onHand());

        // Goods on the way are still ours: the books agree now and after they arrive,
        // and the System check "fix" has nothing to write off.
        $this->assertPostConditions();
        $this->assertNull(app(OpeningBalanceService::class)->postOpeningInventory());
        $this->assertTrue(app(ReportService::class)->stockValue()['reconciled']);

        // Only somebody of the receiving branch says it arrived.
        $this->post(route('inventory.transfers.receive', StockTransfer::first()))->assertForbidden();
        $this->app['auth']->user()->branches()->attach($other->id);
        $this->post(route('inventory.transfers.receive', StockTransfer::first()))->assertSessionHasNoErrors();
        $this->assertSame('received', StockTransfer::value('status'));
        $this->assertSame(4.0, (float) StockLevel::where('branch_id', $other->id)->value('qty_on_hand'));
    }

    public function test_payment_screens_arrive_with_the_person_chosen(): void
    {
        $manager = $this->staff('Manager');
        $this->actingAs($manager)->get(route('finance.payments.create', ['supplier_id' => $this->supplier->id]))
            ->assertInertia(fn (Assert $p) => $p->where('preselected', $this->supplier->id));
        $this->actingAs($manager)->get(route('finance.receipts.create', ['customer_id' => 7]))
            ->assertInertia(fn (Assert $p) => $p->where('preselected', 7));
    }
}
