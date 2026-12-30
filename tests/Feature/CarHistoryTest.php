<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\Technician;
use App\Models\User;
use App\Models\VehicleServiceHistory;
use App\Models\WarrantyClaim;
use App\Services\CarHistoryService;
use App\Services\JobCardService;
use App\Services\SalesPostingService;
use App\Services\StockLedgerService;
use App\Services\WorkshopInvoiceService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The life of a car: visits, parts, claims, kilometres, comebacks and work free of charge. */
class CarHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Branch $branch;

    private Customer $customer;

    private CustomerVehicle $car;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();
        (new ChartOfAccountsSeeder)->run();
        (new FinancialPeriodSeeder)->run();
        (new NumberSequenceSeeder)->run();
        $role = Role::create(['name' => 'Superuser', 'description' => 'Superuser']);
        $this->user = User::factory()->create(['password_changed_at' => now()]);
        $this->user->roles()->attach($role->id);
        $this->branch = Branch::factory()->create();
        $this->customer = Customer::create(['customer_number' => 'C1', 'type' => 'business', 'name' => 'Highway Motors', 'payment_terms_days' => 30, 'credit_limit' => 5000]);
        $this->car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'ABC 123 GP', 'year' => 2018]);
        $this->part = Part::factory()->create(['part_number' => 'BP1', 'description' => 'Brake pads']);
        app(StockLedgerService::class)->post($this->part->id, $this->branch, 'OPENING_BALANCE', 20, 100, 'Test', 1);
        $this->actingAs($this->user);
    }

    private function finishedJob(array $more = [], bool $invoice = true): JobCard
    {
        $jobs = app(JobCardService::class);
        $job = $jobs->create($this->branch->id, $more + ['customer_id' => $this->customer->id, 'vehicle_id' => $this->car->id, 'reported_fault' => 'Brakes squeal', 'odometer_in' => 80000]);
        $jobs->transition($job, 'in_progress');
        $jobs->addLabour($job, ['description' => 'Fit pads', 'hours' => 1, 'rate' => 300]);
        $jobs->addPart($job, ['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => 250]);
        $jobs->transition($job, 'completed');
        if ($invoice) {
            app(WorkshopInvoiceService::class)->invoiceJob($job->fresh());
        }

        return $job->fresh(['parts', 'labours']);
    }

    public function test_the_page_shows_visits_counter_purchases_and_claims_newest_first(): void
    {
        $this->travelTo(now()->subDays(60));
        $first = $this->finishedJob();
        $this->travelBack();
        $second = $this->finishedJob(['odometer_in' => 85000, 'reported_fault' => 'Service']);
        $bought = app(SalesPostingService::class)->postInvoice($this->customer, $this->branch->id, [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => 250]], [['method' => 'account', 'amount' => 287.5]], $this->user->id);
        $this->post(route('sales.invoices.car', $bought), ['vehicle_id' => $this->car->id])->assertSessionHasNoErrors();
        $this->post(route('workshop.warranty.store'), ['job_card_part_id' => $first->parts[0]->id, 'fault' => 'Worn in two months', 'claim_amount' => 100])->assertSessionHasNoErrors();

        $claim = WarrantyClaim::firstOrFail();
        $this->assertSame([$first->id, $this->part->id], [$claim->job_card_id, $claim->part_id], 'the claim knows the failed part and the job it was fitted on');

        $this->get(route('workshop.vehicles.show', $this->car))->assertInertia(fn (Assert $p) => $p->component('Workshop/Vehicles/Show')
            ->has('timeline', 4)
            ->where('timeline', fn ($t) => collect($t)->countBy('kind')->all() == ['visit' => 2, 'bought' => 1, 'claim' => 1] && $t[3]['job_id'] === $first->id)
            ->where('kilometres', fn ($k) => collect($k)->pluck('km')->all() === [80000, 85000]));
        $this->assertSame(2, VehicleServiceHistory::count(), 'every invoiced job is one line in the history');
        $this->assertSame(1, count(array_filter(app(CarHistoryService::class)->timeline($this->car), fn ($r) => ($r['job_id'] ?? null) === $second->id)));
    }

    public function test_an_invoice_can_only_be_put_on_a_car_of_the_same_customer(): void
    {
        $other = Customer::create(['customer_number' => 'C2', 'type' => 'business', 'name' => 'Other', 'credit_limit' => 0]);
        $theirs = CustomerVehicle::create(['customer_id' => $other->id, 'registration' => 'X1']);
        $bought = app(SalesPostingService::class)->postInvoice($this->customer, $this->branch->id, [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => 250]], [['method' => 'account', 'amount' => 287.5]], $this->user->id);
        $this->post(route('sales.invoices.car', $bought), ['vehicle_id' => $theirs->id])->assertSessionHasErrors('vehicle_id');
        $this->assertNull($bought->fresh()->vehicle_id);
    }

    public function test_lower_kilometres_need_a_reason(): void
    {
        $this->finishedJob();
        $new = ['branch_id' => $this->branch->id, 'vehicle_id' => $this->car->id, 'odometer_in' => 70000];
        $this->post(route('workshop.jobs.store'), $new)->assertSessionHasErrors('odometer_in');
        $this->assertSame(1, JobCard::count());
        $this->post(route('workshop.jobs.store'), $new + ['odometer_reason' => 'New clock fitted'])->assertSessionHasNoErrors();
        $this->assertTrue(collect(app(CarHistoryService::class)->kilometres($this->car))->last()['lower']);
        $job = JobCard::latest('id')->first();
        $this->patch(route('workshop.jobs.update', $job), ['odometer_in' => 81000])->assertSessionHasNoErrors(); // its own first number does not count against it
        $this->assertSame($this->customer->id, $job->fresh()->customer_id, 'changing one thing leaves the rest');
    }

    public function test_a_car_that_comes_back_soon_is_asked_about_and_can_be_done_free_of_charge(): void
    {
        $first = $this->finishedJob();
        $second = $this->finishedJob(['odometer_in' => 80100], invoice: false);
        $this->get(route('workshop.jobs.show', $second))->assertInertia(fn (Assert $p) => $p->where('job.maybe_comeback.id', $first->id));
        $this->post(route('workshop.jobs.comeback', $second), ['same' => true]);
        $this->assertSame($first->id, $second->fresh()->comeback_of_id);

        $journals = \App\Models\GlJournal::count();
        $this->post(route('workshop.jobs.no-charge', $second), ['reason' => 'Our mistake'])->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $second))->assertInertia(fn (Assert $p) => $p->where('job.is_invoiceable', false)->where('job.next_statuses', ['closed'])
            ->where('job.costing.total_billed', 0)->where('job.costing.parts_cost', 100));
        $this->post(route('workshop.jobs.invoice', $second), [])->assertSessionHasErrors('invoice');
        $this->post(route('workshop.jobs.transition', $second), ['status' => 'closed'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $second->fresh()->status);
        $this->assertSame(2, VehicleServiceHistory::count(), 'a free job is also a visit');
        $this->assertSame($journals, \App\Models\GlJournal::count(), 'closing moves no money');
        $this->assertSame(1, SalesDocument::where('document_type', 'invoice')->count());
    }

    public function test_the_comeback_window_is_the_owners_rule(): void
    {
        $this->travelTo(now()->subDays(20));
        $this->finishedJob();
        $this->travelBack();
        $job = $this->finishedJob(['odometer_in' => 80100], invoice: false);
        $this->assertNotNull(app(CarHistoryService::class)->possibleComeback($job));
        $this->setSetting('workshop.comeback_window_days', 14);
        $this->assertNull(app(CarHistoryService::class)->possibleComeback($job));
    }

    public function test_a_charged_job_cannot_be_closed_without_an_invoice(): void
    {
        $job = $this->finishedJob(invoice: false);
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'closed'])->assertSessionHasErrors('status');
        $this->assertSame('completed', $job->fresh()->status);
    }

    public function test_change_a_car_by_hand(): void
    {
        $this->patch(route('workshop.vehicles.update', $this->car), ['customer_id' => $this->customer->id, 'registration' => 'NEW 1', 'next_service_date' => '2027-03-01', 'next_service_km' => 95000, 'licence_expiry' => '2027-05-31'])->assertSessionHasNoErrors();
        $this->assertSame(['NEW 1', '2027-03-01', 95000, '2027-05-31'], [$this->car->fresh()->registration, $this->car->fresh()->next_service_date->toDateString(), (int) $this->car->fresh()->next_service_km, $this->car->fresh()->licence_expiry->toDateString()]);
        CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'TAKEN', 'is_active' => true]);
        $this->patch(route('workshop.vehicles.update', $this->car), ['customer_id' => $this->customer->id, 'registration' => 'TAKEN'])->assertSessionHasErrors('registration');
    }

    public function test_the_claim_form_knows_who_sold_us_the_part(): void
    {
        $supplier = Supplier::create(['supplier_number' => 'S1', 'name' => 'Brake House', 'type' => 'local', 'is_active' => true]);
        \App\Models\ApprovedSupplier::create(['supplier_id' => $supplier->id, 'part_id' => $this->part->id, 'is_preferred' => true]);
        $job = $this->finishedJob();
        $this->getJson(route('workshop.warranty.fitted', ['q' => 'ABC 123']))->assertOk()->assertJsonPath('fitted.0.id', $job->parts[0]->id)->assertJsonPath('fitted.0.supplier_id', $supplier->id)->assertJsonPath('fitted.0.cost', 100);
        Technician::create(['name' => 'T', 'skill_level' => 'qualified', 'cost_rate' => 1]);
        $this->get(route('workshop.warranty.index', ['fitted' => $job->parts[0]->id]))->assertInertia(fn (Assert $p) => $p->where('start.part_number', 'BP1'));
    }
}
