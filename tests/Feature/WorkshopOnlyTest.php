<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\FeatureService;
use App\Services\Health\HealthCheckRunner;
use App\Services\HomeService;
use App\Services\SetupSteps;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A business that repairs cars and sells no spares: an empty parts list, no counter, no shelves. */
class WorkshopOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $everythingOn = false;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::firstOrFail();
        $this->owner->update(['password_changed_at' => now(), 'password_expires_at' => null]);
        $this->actingAs($this->owner);
        $usual = array_values(array_filter(array_keys(config('features')), fn ($k) => app(FeatureService::class)->default($k, 'workshop')));
        $this->put(route('admin.business-profile.update'), ['type' => 'workshop', 'on' => $usual])->assertSessionHasNoErrors();
    }

    public function test_from_the_first_car_to_the_money_without_a_parts_list(): void
    {
        $this->assertSame(0, Part::count());

        $this->post(route('customers.store'), ['name' => 'Thandi M', 'type' => 'individual', 'phone' => '0820000000', 'payment_terms_days' => 0, 'credit_limit' => 0])->assertSessionHasNoErrors();
        $customer = Customer::where('name', 'Thandi M')->firstOrFail();
        $this->post(route('workshop.vehicles.store'), ['customer_id' => $customer->id, 'registration' => 'DKR 551 L', 'year' => 2016])->assertSessionHasNoErrors();
        $car = CustomerVehicle::firstOrFail();
        $this->post(route('workshop.jobs.store'), ['branch_id' => Branch::value('id'), 'vehicle_id' => $car->id, 'reported_fault' => 'Overheats', 'odometer_in' => 120000])->assertSessionHasNoErrors();
        $job = JobCard::firstOrFail();
        // A workshop asks first: nothing starts before somebody said yes.
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'in_progress'])->assertSessionHasErrors('status');
        $this->post(route('workshop.estimates.agreed', $job), ['name' => 'Thandi M'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.labour.store', $job), ['description' => 'Fit water pump', 'hours' => 2, 'rate' => 400])->assertSessionHasNoErrors();
        $this->get(route('workshop.parts.buying', $job))->assertOk()->assertJsonPath('markup', fn ($m) => $m > 0);
        $this->post(route('workshop.parts.bought', $job), ['description' => 'Water pump Polo 1.4', 'qty' => 1, 'supplier' => 'Corner Spares', 'total' => 575, 'with_vat' => true, 'slip' => '771', 'paid_from' => 'bank', 'unit_price' => 700])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $job))->assertOk()->assertInertia(fn (Assert $p) => $p->where('job.invoice_total', 1725)->where('job.costing.parts_cost', 500));
        $this->post(route('workshop.jobs.invoice', $job), ['payments' => [['method' => 'cash', 'amount' => 1725, 'tendered' => 1800]]])->assertSessionHasNoErrors();

        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $this->get(route('sales.invoices.show', $invoice))->assertOk();
        $this->get(route('sales.invoices.print', $invoice))->assertOk();
        $this->get(route('reports.cashup'))->assertOk();
        $red = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->map(fn ($r) => $r['label'].': '.$r['message'])->values()->all();
        $this->assertSame([], $red);
    }

    public function test_work_by_another_business_for_a_fleet_that_pays(): void
    {
        $fleet = Customer::create(['customer_number' => 'FL-9', 'name' => 'Fleet', 'type' => 'fleet', 'is_active' => true, 'credit_limit' => 9000, 'needs_order_number' => true]);
        $driver = Customer::create(['customer_number' => 'DR-9', 'name' => 'Driver', 'type' => 'individual', 'is_active' => true]);
        $car = CustomerVehicle::create(['customer_id' => $driver->id, 'registration' => 'FLT 9 L']);
        $this->post(route('workshop.jobs.store'), ['branch_id' => Branch::value('id'), 'vehicle_id' => $car->id, 'reported_fault' => 'Pulls left'])->assertSessionHasNoErrors();
        $job = JobCard::firstOrFail();
        $this->post(route('workshop.estimates.agreed', $job), ['name' => 'Fleet office']);
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->post(route('workshop.outside.store', $job), ['description' => 'Alignment', 'outside_by' => 'Tyre King', 'price' => 400])->assertSessionHasNoErrors();
        $this->post(route('workshop.outside.bill', $job->labours()->firstOrFail()), ['total' => 287.5, 'with_vat' => true, 'paid_from' => 'later'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.payer', $job), ['bill_to_customer_id' => $fleet->id, 'order_number' => 'PO 1'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.invoice', $job), ['payments' => []])->assertSessionHasNoErrors();
        $this->assertSame([460.0, 0.0], [$fleet->fresh()->arBalance(), $driver->fresh()->arBalance()]);
        $this->assertSame(250.0, $job->fresh()->totalCost());
        $this->assertSame([], collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->pluck('label')->all());
    }

    public function test_the_screens_speak_of_cars_and_not_of_a_shop(): void
    {
        $home = app(HomeService::class)->tasks($this->owner);
        $this->assertSame('workshop.jobs.create', $home[0]['route']);
        $this->assertNotContains('sales.pos', array_column($home, 'route'));

        $steps = collect(app(SetupSteps::class)->all())->keyBy('key');
        $this->assertSame(['Customers', 'First job', 'workshop.jobs.create'], [$steps['goods']['label'], $steps['printing']['label'], $steps['printing']['route']]);
        $this->assertArrayHasKey('mechanics', $steps->all());
        $this->get(route('my-business.setup'))->assertOk();

        foreach (['sales.pos', 'inventory.stock-takes.index', 'inventory.labels.index', 'inventory.reorder.index', 'inventory.bins.index'] as $hidden) {
            $this->get(route($hidden))->assertForbidden();
        }
        foreach (['workshop.board', 'workshop.jobs.index', 'workshop.parts.index', 'inventory.parts.index', 'purchasing.orders.index', 'sales.invoices.index', 'sales.quotes.index', 'finance.today', 'my-business.overview', 'dashboard'] as $open) {
            $this->get(route($open))->assertOk();
        }
    }
}
