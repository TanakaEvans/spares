<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\JobCardNote;
use App\Models\SalesDocument;
use App\Models\VehicleAdvisedWork;
use App\Models\WorkshopFollowUp;
use App\Services\FollowUpService;
use App\Services\ForgetCustomer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Customers to call again. */
class FollowUpTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private int $made = 0;

    private function car(array $with = []): CustomerVehicle
    {
        $n = ++$this->made;
        $owner = Customer::create(['customer_number' => "F{$n}", 'name' => "Owner {$n}", 'phone' => '082000000'.$n, 'type' => 'individual', 'is_active' => true]);

        return CustomerVehicle::create($with + ['customer_id' => $owner->id, 'registration' => "FUP {$n} L", 'is_active' => true]);
    }

    private function visit(CustomerVehicle $car, string $status, int $daysAgo, ?int $km = null): JobCard
    {
        $n = ++$this->made;
        $job = JobCard::create(['job_number' => "FJ{$n}", 'branch_id' => $this->north->id, 'customer_id' => $car->customer_id, 'vehicle_id' => $car->id, 'status' => $status, 'opened_by' => $this->owner->id, 'reported_fault' => 'Brakes', 'odometer_in' => $km]);
        $job->forceFill(['created_at' => now()->subDays($daysAgo), 'completed_at' => $status === 'open' ? null : now()->subDays($daysAgo)])->save();

        return $job;
    }

    private function cars(string $kind, string $list = 'due'): array
    {
        return collect(app(FollowUpService::class)->lists($kind)[$list])->pluck('car')->map(fn ($c) => substr($c, 0, 7))->all();
    }

    public function test_the_service_list_and_what_takes_a_car_off_it(): void
    {
        $late = $this->car(['next_service_date' => today()->subDays(5)]);
        $soon = $this->car(['next_service_date' => today()->addDays(10)]);
        $this->car(['next_service_date' => today()->addDays(40)]);
        $this->car(['next_service_date' => today()->subMonths(8)]); // stayed away too long
        $here = $this->car(['next_service_date' => today()]);
        $this->visit($here, 'open', 0);
        $no = $this->car(['next_service_date' => today()]);
        $no->customer->update(['no_follow_ups' => true]);
        $this->assertSame([$late->registration, $soon->registration], $this->cars('service'));

        $this->actingAs($this->owner)->get(route('workshop.follow-ups.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('show', 'service')->where('tabs.0.count', 2)->where('due.0.late', true)
            ->where('due.0.whatsapp', fn ($w) => str_contains($w, 'wa.me/2782') && ! str_contains($w, '%7B')));
        $this->post(route('workshop.follow-ups.contact', $late), ['kind' => 'service', 'answer' => 'asked', 'channel' => 'whatsapp'])->assertSessionHasNoErrors();
        $this->post(route('workshop.follow-ups.contact', $soon), ['kind' => 'service', 'answer' => 'not_now'])->assertSessionHasNoErrors();
        $this->post(route('workshop.follow-ups.contact', $soon), ['kind' => 'service', 'answer' => 'happy'])->assertSessionHasErrors('follow_up');
        $this->assertSame([[], [$late->registration]], [$this->cars('service'), $this->cars('service', 'asked')]);
        $this->assertSame(1, CustomerNote::count()); // "not now" without words is nothing to read

        $this->travel(31)->days();
        $this->assertSame([$late->registration, $soon->registration], array_slice($this->cars('service'), 0, 2));
        $this->post(route('workshop.follow-ups.never', $late->customer))->assertSessionHasNoErrors();
        $this->assertNotContains($late->registration, $this->cars('service'));
    }

    public function test_a_car_that_drives_much_is_due_sooner(): void
    {
        $car = $this->car(['next_service_date' => today()->addMonths(10), 'next_service_km' => 21000]);
        $this->visit($car, 'closed', 100, 10000);
        $this->visit($car, 'closed', 0, 20000); // 100 km a day: 1 000 km is ten days
        $old = $this->car(['next_service_km' => 5000]);
        $this->visit($old, 'closed', 3, 6000);
        $unknown = $this->car(['next_service_km' => 50000]);
        $this->artisan('workshop:work --night')->assertSuccessful();
        $this->assertSame([today()->addDays(10)->toDateString(), today()->subDays(3)->toDateString(), null],
            [$car->fresh()->service_due_on->toDateString(), $old->fresh()->service_due_on->toDateString(), $unknown->fresh()->service_due_on]);
        $this->assertSame([$old->registration, $car->registration], $this->cars('service'));

        $this->actingAs($this->owner)->patch(route('workshop.vehicles.update', $car), ['customer_id' => $car->customer_id, 'registration' => $car->registration, 'next_service_km' => null, 'next_service_date' => null])->assertSessionHasNoErrors();
        $this->assertNull($car->fresh()->service_due_on);
    }

    public function test_advised_work_with_safety_first_and_the_licence_disc(): void
    {
        [$a, $b, $done] = [$this->car(), $this->car(), $this->car()];
        VehicleAdvisedWork::create(['vehicle_id' => $a->id, 'description' => 'Wipers', 'priority' => 'next_service', 'amount_incl' => 200]);
        VehicleAdvisedWork::create(['vehicle_id' => $b->id, 'description' => 'Shocks', 'priority' => 'soon', 'amount_incl' => 900]);
        VehicleAdvisedWork::create(['vehicle_id' => $b->id, 'description' => 'Brake hose', 'priority' => 'safety', 'amount_incl' => 600]);
        VehicleAdvisedWork::create(['vehicle_id' => $done->id, 'description' => 'Belt', 'status' => 'done']);
        $this->assertSame([$b->registration, $a->registration], $this->cars('advised'));
        $row = app(FollowUpService::class)->lists('advised')['due'][0];
        $this->assertSame('Shocks, Brake hose', $row['work']);

        $disc = $this->car(['licence_expiry' => today()->addDays(9)]);
        $this->car(['licence_expiry' => today()->addDays(90)]);
        $this->assertSame([$disc->registration], $this->cars('licence'));
    }

    public function test_how_was_it_and_a_problem_reaches_the_job(): void
    {
        [$a, $b, $c] = [$this->car(), $this->car(), $this->car()];
        $one = $this->visit($a, 'closed', 4);
        $two = $this->visit($b, 'invoiced', 3);
        $this->visit($c, 'closed', 1); // too soon to ask
        $this->assertCount(2, $this->cars('how'));
        $this->actingAs($this->owner);
        $this->post(route('workshop.follow-ups.contact', $a), ['kind' => 'how', 'answer' => 'asked', 'channel' => 'whatsapp', 'job_id' => $one->id])->assertSessionHasNoErrors();
        $this->assertSame([[$b->registration], [$a->registration]], [$this->cars('how'), $this->cars('how', 'asked')]);
        $this->post(route('workshop.follow-ups.contact', $a), ['kind' => 'how', 'answer' => 'happy', 'channel' => 'phone', 'job_id' => $one->id]);
        $this->assertSame([], $this->cars('how', 'asked'));

        $this->post(route('workshop.follow-ups.contact', $b), ['kind' => 'how', 'answer' => 'problem', 'job_id' => $one->id, 'note' => 'x'])->assertSessionHasErrors('follow_up'); // the job of another car
        $this->post(route('workshop.follow-ups.contact', $b), ['kind' => 'how', 'answer' => 'problem', 'job_id' => $two->id])->assertSessionHasErrors('note');
        $this->post(route('workshop.follow-ups.contact', $b), ['kind' => 'how', 'answer' => 'problem', 'job_id' => $two->id, 'note' => 'Still squeaks'])->assertSessionHasNoErrors();
        $this->assertSame([$two->id, 'The customer says: Still squeaks'], [JobCardNote::first()->job_card_id, JobCardNote::first()->text]);
        $this->get(route('workshop.jobs.show', $two))->assertInertia(fn (Assert $p) => $p->where('notes.0.open', true));
    }

    public function test_the_report_counts_a_car_once_and_only_visits_after_the_question(): void
    {
        [$came, $not] = [$this->car(['next_service_date' => today()]), $this->car(['next_service_date' => today()])];
        $this->visit($not, 'closed', 5); // before we asked
        $this->actingAs($this->owner);
        foreach ([$came, $came, $not] as $car) {
            $this->post(route('workshop.follow-ups.contact', $car), ['kind' => 'service', 'answer' => 'asked', 'channel' => 'phone']);
        }
        $this->travel(10)->days();
        $invoice = SalesDocument::create(['document_type' => 'invoice', 'document_number' => 'FI-1', 'branch_id' => $this->north->id, 'customer_id' => $came->customer_id, 'document_date' => today(), 'status' => 'posted', 'total_incl' => 1500, 'deposits_total' => 100, 'created_by' => $this->owner->id]);
        $this->visit($came, 'invoiced', 0)->update(['sales_document_id' => $invoice->id]);
        $from = today()->subDays(20)->toDateString();
        $this->assertSame([['kind' => 'Service due', 'asked' => 2, 'came' => 1, 'value' => 1400.0]], app(FollowUpService::class)->brought($from, today()->toDateString(), null));
        $this->get(route('reports.workshop.index', ['from' => $from]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('brought.0.came', 1));

        app(ForgetCustomer::class)->forget($not->customer->fresh(), $this->owner->id);
        $this->assertSame(0, WorkshopFollowUp::where('customer_id', $not->customer_id)->count());

        $this->turn('workshop.follow_ups', false);
        $this->get(route('workshop.follow-ups.index'))->assertForbidden();
    }
}
