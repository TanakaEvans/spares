<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\GlJournalLine;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\GrnPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\JobCardService;
use App\Services\StockLedgerService;
use App\Services\StockMovementService;
use App\Services\StockTakeService;
use App\Services\WorkshopInvoiceService;
use App\Support\Books;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemRouteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Asked for, handed over, ordered, sent by another branch, bought nearby, brought by the customer. */
class PartsForJobsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Branch $branch;

    private Customer $customer;

    private Part $pads;

    private JobCard $job;

    protected function setUp(): void
    {
        parent::setUp();
        (new CurrencySeeder)->run();
        (new ChartOfAccountsSeeder)->run();
        (new FinancialPeriodSeeder)->run();
        (new NumberSequenceSeeder)->run();
        $role = Role::create(['name' => 'Superuser', 'description' => 'Superuser']);
        $this->user = User::factory()->create(['password_changed_at' => now()]);
        $this->user->roles()->attach($role->id);
        $this->branch = Branch::factory()->create();
        $this->customer = Customer::create(['customer_number' => 'C1', 'type' => 'business', 'name' => 'Highway Motors', 'payment_terms_days' => 30, 'credit_limit' => 90000]);
        $this->pads = Part::factory()->create(['part_number' => 'BP1', 'description' => 'Brake pads']);
        $this->actingAs($this->user);
        $this->job = $this->openJob('ABC 123 GP');
        $this->storeroom(true);
    }

    private function storeroom(bool $on): void
    {
        $this->setSetting('feature.workshop.storeroom_issues', $on);
    }

    private function openJob(string $plate, array $more = []): JobCard
    {
        $car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => $plate]);
        $job = app(JobCardService::class)->create($this->branch->id, $more + ['customer_id' => $this->customer->id, 'vehicle_id' => $car->id, 'reported_fault' => 'Brakes']);

        return app(JobCardService::class)->transition($job, 'in_progress');
    }

    private function stock(int $qty, ?Branch $at = null): void
    {
        app(StockLedgerService::class)->post($this->pads->id, $at ?? $this->branch, 'OPENING_BALANCE', $qty, 100, 'Test', 1);
    }

    private function askFor(int $qty, ?JobCard $job = null): void
    {
        $this->post(route('workshop.jobs.parts.store', $job ?? $this->job), ['part_id' => $this->pads->id, 'qty' => $qty, 'unit_price' => 250])->assertSessionHasNoErrors();
    }

    private function level(?Branch $at = null): StockLevel
    {
        return StockLevel::where('part_id', $this->pads->id)->where('branch_id', ($at ?? $this->branch)->id)->first();
    }

    public function test_a_part_is_asked_for_kept_aside_and_handed_over(): void
    {
        $this->stock(5);
        $this->askFor(2);
        $line = $this->job->parts()->first();
        $this->assertSame(['requested', 5.0, 3.0], [$line->status, (float) $this->level()->qty_on_hand, $this->level()->qty_available]);

        // The job that was promised first stands at the top.
        $soon = $this->openJob('SOON 1 GP', ['promised_at' => now()->addHour()->toDateTimeString()]);
        $this->askFor(1, $soon);
        $this->get(route('workshop.parts.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Workshop/Parts/Index')
            ->has('lines', 2)->where('lines.0.job_number', $soon->job_number)->where('lines.1.enough', true)->where('lines.1.on_shelf', 4));

        $this->post(route('workshop.parts.hand-over', $line))->assertSessionHas('success');
        $this->assertSame(['issued', 3.0, 1.0], [$line->fresh()->status, (float) $this->level()->qty_on_hand, (float) $this->level()->qty_reserved]);
        $this->assertSame(200.0, (float) GlJournalLine::whereHas('account', fn ($q) => $q->where('account_code', Books::COST_OF_SALES))->sum('debit'));
    }

    public function test_a_job_cannot_finish_while_a_part_is_open_and_not_needed_lets_it_go(): void
    {
        $this->stock(5);
        $this->askFor(2);
        $this->post(route('workshop.jobs.transition', $this->job), ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->post(route('workshop.jobs.parts.not-needed', $this->job->parts()->first()))->assertSessionHas('success');
        $this->assertSame(5.0, $this->level()->qty_available);
        $this->post(route('workshop.jobs.transition', $this->job), ['status' => 'completed'])->assertSessionHasNoErrors();

        $other = $this->openJob('XYZ 9 GP');
        $this->askFor(3, $other);
        $this->assertSame(2.0, $this->level()->qty_available);
        $this->post(route('workshop.jobs.transition', $other), ['status' => 'cancelled']);
        $this->assertSame(5.0, $this->level()->qty_available);
    }

    public function test_a_missing_part_is_ordered_kept_aside_on_arrival_and_everybody_is_told(): void
    {
        $this->stock(1);
        $this->askFor(3);
        $line = $this->job->parts()->first();
        $this->assertSame(1.0, (float) $line->qty_kept);
        $this->post(route('workshop.jobs.parts.order', $line))->assertSessionHas('success');
        $this->assertSame(['wanted', 'awaiting_parts'], [$line->fresh()->status, $this->job->fresh()->status]);

        $supplier = Supplier::create(['supplier_number' => 'S1', 'name' => 'Midas', 'type' => 'local', 'payment_terms_days' => 30, 'lead_time_days' => 1, 'is_active' => true]);
        $this->get(route('inventory.reorder.index'))->assertInertia(fn (Assert $p) => $p->has('forJobs', 1)->where('forJobs.0.suggested_qty', 2)->where('forJobs.0.job_number', $this->job->job_number));
        $this->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->branch->id, 'rows' => [['part_id' => $this->pads->id, 'qty' => 2, 'supplier_id' => $supplier->id, 'cost' => 100, 'job_part_id' => $line->id]]])->assertSessionHasNoErrors();
        $this->get(route('inventory.reorder.index'))->assertInertia(fn (Assert $p) => $p->has('forJobs', 0)); // ordered once is enough
        $order = PurchaseOrder::with('lines')->first();
        $this->get(route('purchasing.orders.show', $order))->assertInertia(fn (Assert $p) => $p->where('order.lines.0.for_job.job_number', $this->job->job_number));

        app(GrnPostingService::class)->receive($order, [['po_line_id' => $order->lines[0]->id, 'qty_received' => 2]], 'DN1', $this->user->id);
        $this->assertSame(['arrived', 3.0], [$line->fresh()->status, (float) $line->fresh()->qty_kept]);
        $this->assertSame(0.0, $this->level()->qty_available); // the till cannot sell it
        $this->assertStringContainsString($this->job->job_number, $this->user->notifications()->first()->data['message']);

        $this->post(route('workshop.parts.hand-over', $line));
        $this->assertSame(['issued', 'in_progress', 0.0], [$line->fresh()->status, $this->job->fresh()->status, (float) $this->level()->qty_reserved]);
    }

    public function test_a_mechanic_asks_and_the_storeman_hands_over(): void
    {
        foreach (['Mechanic', 'Inventory Clerk'] as $role) {
            $people[] = $user = User::factory()->create(['password_changed_at' => now()]);
            $user->roles()->attach(Role::firstOrCreate(['name' => $role], ['description' => $role])->id);
        }
        (new SystemRouteSeeder)->run();
        (new RolePermissionSeeder)->run();
        cache()->flush();
        [$mechanic, $storeman] = $people;
        $this->stock(5);

        $this->actingAs($mechanic);
        $this->askFor(1);
        $this->askFor(2);
        [$one, $two] = $this->job->parts()->orderBy('id')->get()->all();
        $this->post(route('workshop.jobs.parts.issue', [$this->job, $one]))->assertForbidden();
        $this->post(route('workshop.parts.hand-over', $one))->assertForbidden();
        $this->post(route('workshop.parts.bought', $this->job), [])->assertForbidden();
        $this->post(route('workshop.jobs.parts.not-needed', $two))->assertSessionHas('success'); // asked for by mistake

        $this->actingAs($storeman)->get(route('workshop.parts.index'))->assertOk();
        $this->post(route('workshop.jobs.parts.not-needed', $one))->assertForbidden();
        $this->post(route('workshop.parts.hand-over', $one))->assertSessionHas('success');
    }

    public function test_another_branch_sends_it(): void
    {
        $there = Branch::factory()->create();
        $this->stock(4, $there);
        $this->askFor(2);
        $line = $this->job->parts()->first();
        $this->post(route('workshop.jobs.parts.ask-branch', $line), ['branch_id' => $there->id])->assertSessionHas('success');
        $this->post(route('workshop.jobs.parts.ask-branch', $line), ['branch_id' => $there->id])->assertSessionHasErrors('part');
        $this->assertCount(0, app(\App\Services\ReorderService::class)->forJobs());
        $move = StockTransfer::first();
        app(StockMovementService::class)->dispatchTransfer($move);
        app(StockMovementService::class)->receiveTransfer($move->fresh());
        $this->assertSame(['arrived', 2.0], [$line->fresh()->status, (float) $line->fresh()->qty_kept]);
    }

    /** A workshop without a parts list or a stockroom: words, a slip and money are enough. */
    public function test_a_part_bought_nearby_makes_the_order_the_receipt_the_debt_and_the_payment(): void
    {
        $this->storeroom(false);
        $this->assertSame(0, PartCategory::where('code', 'MISC')->count());
        $buy = ['description' => 'Water pump Polo 1.4', 'qty' => 2, 'supplier' => 'Corner Spares', 'total' => 230, 'with_vat' => true, 'slip' => 'A77'];
        $this->post(route('workshop.parts.bought', $this->job), $buy + ['paid_from' => 'till'])->assertSessionHasErrors('paid_from'); // no cash in the till
        $this->assertSame(0, PurchaseOrder::count());

        $this->post(route('workshop.parts.bought', $this->job), $buy + ['paid_from' => 'bank', 'unit_price' => 150])->assertSessionHasNoErrors();
        $line = $this->job->parts()->first();
        $this->assertSame(['issued', 'Water pump Polo 1.4', 100.0, 300.0], [$line->status, $line->description, (float) $line->unit_cost, $line->charged()]);
        $order = PurchaseOrder::first();
        $this->assertSame(['Corner Spares', 200.0], [$order->supplier->name, (float) $order->total]);
        $invoice = SupplierInvoice::first();
        $this->assertSame(['posted', 'A77', 230.0, 0.0], [$invoice->status, $invoice->supplier_ref, (float) $invoice->total, $order->supplier->fresh()->apBalance()]);

        // The same words find the same part; paid later it is a debt; without a price the usual markup counts.
        $this->post(route('workshop.parts.bought', $this->job), ['qty' => 1, 'total' => 100, 'with_vat' => false, 'paid_from' => 'later', 'slip' => 'A78'] + $buy)->assertSessionHasNoErrors();
        $this->assertSame(1, Part::where('description', 'Water pump Polo 1.4')->count());
        $this->assertSame([100.0, 140.0], [$order->supplier->fresh()->apBalance(), (float) $this->job->parts()->latest('id')->first()->unit_price]);
        $this->assertSame(0.0, (float) StockLevel::where('part_id', $line->part_id)->value('qty_on_hand'));
        $this->assertHealthy();
    }

    public function test_a_part_that_was_asked_for_can_be_bought_nearby_and_a_large_one_needs_approval(): void
    {
        $this->askFor(2);
        $line = $this->job->parts()->first();
        $this->post(route('workshop.jobs.parts.order', $line));
        $buy = ['line_id' => $line->id, 'qty' => 2, 'supplier' => 'Corner Spares', 'total' => 200, 'with_vat' => false, 'paid_from' => 'later'];
        $this->post(route('workshop.parts.bought', $this->job), ['qty' => 1] + $buy)->assertSessionHasErrors('qty');
        $this->post(route('workshop.parts.bought', $this->job), $buy)->assertSessionHasNoErrors();
        $this->assertSame(['issued', 250.0, 'in_progress', 1], [$line->fresh()->status, (float) $line->fresh()->unit_price, $this->job->fresh()->status, $this->job->parts()->count()]);
        $this->post(route('workshop.parts.bought', $this->job), $buy)->assertSessionHasErrors('part'); // not twice
    }

    public function test_the_customers_own_part_and_small_items(): void
    {
        $this->setSetting('workshop.sundries_pct', 5);
        $this->setSetting('workshop.sundries_max', 40);
        $jobs = app(JobCardService::class);
        $this->post(route('workshop.jobs.parts.brought', $this->job), ['description' => 'Own oil filter', 'qty' => 1])->assertSessionHas('success');
        $jobs->addLabour($this->job, ['description' => 'Service', 'hours' => 2, 'rate' => 300]);
        $this->get(route('workshop.jobs.show', $this->job))->assertOk()->assertInertia(fn (Assert $p) => $p->where('job.parts.0.status', 'brought')->where('job.costing.small_items', 30)->where('job.invoice_total', 724.5));
        $jobs->addLabour($this->job, ['description' => 'Brakes', 'hours' => 2, 'rate' => 300]);
        $jobs->transition($this->job->fresh(), 'completed');
        $invoice = app(WorkshopInvoiceService::class)->invoiceJob($this->job->fresh());
        $this->assertSame([3, 1240.0], [$invoice->lines->count(), (float) $invoice->subtotal_excl]); // never more than 40
        $this->assertFalse($invoice->lines->contains('description', 'Own oil filter'));
        $this->assertHealthy();
    }

    public function test_a_stock_count_explains_what_the_workshop_has(): void
    {
        $this->stock(10);
        $take = app(StockTakeService::class)->start($this->branch->id, 'full', [], $this->user->id);
        $this->travel(5)->minutes();
        $this->askFor(2);
        $this->post(route('workshop.parts.hand-over', $this->job->parts()->first()));
        $this->askFor(3);
        $this->get(route('inventory.stock-takes.show', $take))->assertInertia(fn (Assert $p) => $p->where('take.lines.0.kept_for_jobs', 3)->where('take.lines.0.gone_to_jobs', 2));
    }

    private function assertHealthy(): void
    {
        $this->assertCount(0, app(StockLedgerService::class)->verifyIntegrity());
        $red = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->map(fn ($r) => $r['label'].': '.$r['message'])->values()->all();
        $this->assertSame([], $red);
    }
}
