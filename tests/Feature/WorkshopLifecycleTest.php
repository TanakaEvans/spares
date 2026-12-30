<?php

namespace Tests\Feature;

use App\Models\CustomerVehicle;
use App\Models\InspectionTemplate;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use App\Models\JobFinding;
use App\Models\JobInspection;
use App\Models\Technician;
use App\Models\VehicleAdvisedWork;
use App\Models\WorkshopBay;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** From inspection to handover (docs/product/17-inner-menus.md). */
class WorkshopLifecycleTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private function newJob(string $plate = 'LIFE 1 L'): JobCard
    {
        (new NumberSequenceSeeder)->run();
        $car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => $plate]);
        $this->actingAs($this->owner)->post(route('workshop.jobs.store'), ['branch_id' => $this->north->id, 'vehicle_id' => $car->id])->assertSessionHasNoErrors();

        return JobCard::latest('id')->firstOrFail();
    }

    public function test_a_finding_of_an_inspection_becomes_work_on_the_quotation(): void
    {
        $this->turn('workshop.estimates', true);
        $job = $this->newJob();
        $template = InspectionTemplate::create(['name' => 'Full', 'items' => ['Brakes', 'Tyres', 'Lights'], 'is_active' => true]);
        $this->post(route('workshop.inspections.store', $job), ['template_id' => $template->id])->assertSessionHasNoErrors();
        $this->put(route('workshop.inspections.update', JobInspection::sole()), ['answers' => [['answer' => 'bad', 'note' => 'worn'], ['answer' => 'good'], ['answer' => 'soon']], 'finish' => true])->assertSessionHasNoErrors();
        [$brakes, $lights] = JobFinding::orderBy('id')->get()->all();

        $this->post(route('workshop.findings.decide', $brakes), ['do' => 'propose', 'hours' => 2, 'rate' => 400])->assertSessionHasNoErrors();
        $this->post(route('workshop.findings.decide', $lights), ['do' => 'later'])->assertSessionHasNoErrors();
        $this->assertSame(['proposed', 'later'], [$brakes->fresh()->state, $lights->fresh()->state]);
        $this->assertSame([1, 0], [$job->allLabours()->count(), $job->labours()->count()]); // not work until the customer says yes
        $this->assertSame(1, VehicleAdvisedWork::count());
        $this->post(route('workshop.findings.decide', $brakes), ['do' => 'dismiss'])->assertSessionHasErrors('finding');
    }

    public function test_a_quotation_that_changes_after_sending_gets_a_new_revision(): void
    {
        $this->turn('workshop.estimates', true);
        $job = $this->newJob();
        $this->post(route('workshop.jobs.labour.store', $job), ['description' => 'Pads', 'hours' => 1, 'rate' => 400]);
        $estimate = $job->estimates()->sole();
        $this->post(route('workshop.estimates.send', $estimate), ['via' => 'print'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.labour.store', $job), ['description' => 'Discs', 'hours' => 1, 'rate' => 400])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [$job->estimates()->count(), $estimate->fresh()->revision]);
        $this->assertStringContainsString('rev 2', $estimate->fresh()->called());
    }

    public function test_one_bay_holds_one_car(): void
    {
        [$one, $two] = [$this->newJob(), $this->newJob('LIFE 2 L')];
        $bay = WorkshopBay::create(['branch_id' => $this->north->id, 'name' => 'Lift 1', 'is_active' => true]);
        $sipho = Technician::create(['name' => 'Sipho', 'branch_id' => $this->north->id, 'is_active' => true]);
        $this->patch(route('workshop.assignments.job', $one), ['technician_id' => $sipho->id, 'bay_id' => $bay->id])->assertSessionHasNoErrors();
        $this->patch(route('workshop.assignments.job', $two), ['bay_id' => $bay->id])->assertSessionHasErrors();
        $this->assertSame([$bay->id, null, $sipho->id], [$one->fresh()->bay_id, $two->fresh()->bay_id, $one->fresh()->technician_id]);
    }

    public function test_a_car_is_handed_over_only_after_the_invoice_and_without_checklists(): void
    {
        $job = $this->newJob();
        $this->post(route('workshop.handover.store', $job), ['collected_by' => 'Lerato'])->assertSessionHasErrors('check');
        $job->update(['status' => 'invoiced']);
        $this->post(route('workshop.handover.store', $job), ['collected_by' => 'Lerato'])->assertSessionHasNoErrors();
        $this->assertSame('Lerato', $job->check()->sole()->collected_by);
        $this->assertTrue(JobCardEvent::where('job_card_id', $job->id)->exists());
        $this->get(route('workshop.jobs.show', $job))->assertOk()->assertInertia(fn (Assert $p) => $p->has('history')->has('inspections')->has('choices.bays'));
    }
}
