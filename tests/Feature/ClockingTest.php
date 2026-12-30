<?php

namespace Tests\Feature;

use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\JobCardNote;
use App\Models\Role;
use App\Models\SystemRoute;
use App\Models\Technician;
use App\Models\TechnicianDay;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Services\ClockingService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemRouteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** The mechanics' own screen: one job at a time, honest times, and no prices. */
class ClockingTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private Technician $sipho;

    private Technician $thabo;

    private User $tablet;

    private int $made = 0;

    private function ready(): void
    {
        $this->travelTo(today()->startOfWeek()->addDay()->setTime(8, 0));
        $this->turn('workshop.clocking', true);
        $this->sipho = Technician::create(['name' => 'Sipho', 'branch_id' => $this->north->id, 'is_active' => true, 'cost_rate' => 100]);
        $this->thabo = Technician::create(['name' => 'Thabo', 'branch_id' => $this->north->id, 'is_active' => true, 'cost_rate' => 60]);
        app(ClockingService::class)->setPin($this->sipho, '1234');
        app(ClockingService::class)->setPin($this->thabo, '9876');
        (new SystemRouteSeeder)->run();
        $role = Role::firstOrCreate(['name' => 'Workshop tablet'], ['description' => 'Tablet']);
        $role->systemRoutes()->sync(RolePermissionSeeder::expand(RolePermissionSeeder::DEFAULTS['Workshop tablet'], SystemRoute::pluck('id', 'name')));
        $this->tablet = User::factory()->create(['password_changed_at' => now()]);
        $this->tablet->roles()->sync([$role->id]);
        $this->tablet->branches()->sync([$this->north->id]);
        $this->actingAs($this->tablet);
    }

    private function job(array $with = []): JobCard
    {
        $n = ++$this->made;

        return JobCard::create($with + ['job_number' => "J{$n}", 'branch_id' => $this->north->id, 'customer_id' => $this->customer->id, 'technician_id' => $this->sipho->id, 'status' => 'allocated', 'opened_by' => $this->owner->id, 'reported_fault' => 'Knocks',
            'vehicle_id' => CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => "CLK {$n} L"])->id]);
    }

    private function enter(Technician $who, string $pin): TestResponse
    {
        return $this->from(route('workshop.my-jobs.index'))->post(route('workshop.my-jobs.enter'), ['technician_id' => $who->id, 'pin' => $pin]);
    }

    private function press(string $what, ?JobCard $job = null, array $data = []): TestResponse
    {
        return $this->from(route('workshop.my-jobs.index'))->post(route("workshop.my-jobs.{$what}", $job ? [$job] : []), $data);
    }

    public function test_the_tablet_opens_one_screen_and_the_name_is_forgotten(): void
    {
        $this->ready();
        $this->job();
        $this->get(route('workshop.jobs.index'))->assertForbidden();
        $this->get(route('workshop.my-jobs.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('who', null)->has('mechanics', 2)->missing('mechanics.0.pin')->missing('jobs'));
        $this->enter($this->sipho, '1234')->assertSessionHasNoErrors();
        $page = $this->get(route('workshop.my-jobs.index'))->assertInertia(fn (Assert $p) => $p->where('who.name', 'Sipho')->has('jobs', 1)->where('jobs.0.may_start', true));
        foreach (['price', 'rate', 'cost', 'total', 'charged'] as $money) {
            $this->assertStringNotContainsString("\"{$money}", json_encode($page->inertiaProps('jobs')));
        }

        $this->travel(6)->minutes();
        $this->get(route('workshop.my-jobs.index'))->assertInertia(fn (Assert $p) => $p->where('who', null));
        $this->press('start', JobCard::first())->assertSessionHasErrors('pin');
        $this->assertSame(0, TechnicianTimeLog::count());
    }

    public function test_three_wrong_pins_close_the_name_for_a_minute(): void
    {
        $this->ready();
        $this->enter($this->sipho, '1111')->assertSessionHasErrors('pin');
        $this->enter($this->sipho, '2222');
        $this->enter($this->sipho, '3333');
        $this->enter($this->sipho, '1234')->assertSessionHasErrors('pin'); // the right one, but too soon
        $this->enter($this->thabo, '9876')->assertSessionHasNoErrors(); // nobody else is stopped
        $this->travel(61)->seconds();
        $this->enter($this->sipho, '1234')->assertSessionHasNoErrors();
        $this->assertNotSame('1234', $this->sipho->fresh()->pin);
    }

    public function test_starting_one_job_stops_the_other(): void
    {
        $this->ready();
        [$a, $b] = [$this->job(), $this->job()];
        $this->enter($this->sipho, '1234');
        $this->press('start', $a)->assertSessionHasNoErrors();
        $this->press('start', $a); // pressed twice
        $this->assertSame(['in_progress', 1, 1], [$a->fresh()->status, TechnicianTimeLog::count(), TechnicianDay::count()]);
        $this->travel(4)->minutes();
        $this->press('start', $b);
        $logs = TechnicianTimeLog::orderBy('id')->get();
        $this->assertSame([4, 'other_job', null], [$logs[0]->minutes, $logs[0]->stopped_for, $logs[1]->clock_off]);

        // Waiting for a part: the job waits too. A break: it does not.
        $this->press('pause', $b, ['reason' => 'parts']);
        $this->assertSame('awaiting_parts', $b->fresh()->status);
        $this->press('start', $b);
        $this->press('pause', $b, ['reason' => 'break']);
        $this->assertSame('in_progress', $b->fresh()->status);
        $this->assertNull(app(ClockingService::class)->running($this->sipho));

        // The office lets the job wait while the clock runs: Start goes on with it.
        $this->press('start', $b);
        $b->fresh()->update(['status' => 'awaiting_parts']);
        $this->press('start', $b)->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $b->fresh()->status);
    }

    public function test_two_on_one_job_and_the_office_stops_the_clock(): void
    {
        $this->ready();
        $job = $this->job();
        $clock = app(ClockingService::class);
        $clock->start($job, $this->thabo, null);
        $this->enter($this->sipho, '1234');
        $this->press('start', $job);
        $this->press('finish', $job)->assertSessionHasErrors('clock'); // Thabo is still busy
        $this->press('pause', $job, ['reason' => 'parts']);
        $this->assertSame('in_progress', $job->fresh()->status); // because Thabo goes on
        $this->press('start', $job);
        $clock->pause($job, $this->thabo, 'break', null);
        $this->press('finish', $job, ['work_done' => 'New mounting'])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 'New mounting', 0], [$job->fresh()->status, $job->fresh()->work_done, TechnicianTimeLog::whereNull('clock_off')->count()]);

        $second = $this->job();
        $this->press('start', $second);
        $this->actingAs($this->owner)->post(route('workshop.jobs.transition', $second), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(0, TechnicianTimeLog::whereNull('clock_off')->count());
    }

    public function test_figures_and_the_cost_of_a_job_come_from_the_clock(): void
    {
        $this->ready();
        $job = $this->job();
        $job->labours()->create(['description' => 'Clutch', 'hours' => 3, 'rate' => 500, 'line_total' => 1500, 'cost' => 300, 'technician_id' => $this->sipho->id]);
        $this->assertSame(300.0, $job->labourCost());
        $clock = app(ClockingService::class);
        $clock->startDay($this->sipho);
        $clock->start($job, $this->sipho, null);
        $this->travel(2)->hours();
        $clock->finish($job, $this->sipho, null);
        $this->travel(2)->hours();
        $clock->endDay($this->sipho);

        $row = $clock->figures(today()->toDateString(), today()->toDateString())[0];
        $this->assertSame([3.0, 2.0, 4.0, 150.0, 50.0, false], [$row['sold'], $row['on_jobs'], $row['at_work'], (float) $row['efficiency'], (float) $row['use_of_time'], $row['guessed']]);
        $this->assertSame(200.0, $job->fresh()->labourCost()); // two hours of Sipho
        $this->actingAs($this->owner)->get(route('workshop.technicians.show', $this->sipho))->assertOk()->assertInertia(fn (Assert $p) => $p->has('clock', 8)->where('clock.0.sold', 3));
        $this->get(route('reports.workshop.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('clock', 1));
    }

    public function test_a_forgotten_clock_ends_after_a_normal_day_and_is_marked(): void
    {
        $this->ready();
        $clock = app(ClockingService::class);
        $clock->start($this->job(), $this->sipho, null);
        $this->artisan('workshop:work');
        $this->assertNull(TechnicianTimeLog::first()->clock_off); // the same day: still at work
        $this->travel(1)->days();
        $this->artisan('workshop:work')->assertSuccessful();
        $this->assertSame([480, true, true], [TechnicianTimeLog::first()->minutes, TechnicianTimeLog::first()->guessed, TechnicianDay::first()->guessed]);
    }

    public function test_a_part_and_a_finding_reach_the_office(): void
    {
        $this->ready();
        Storage::fake('local');
        $job = $this->job(['status' => 'in_progress']);
        $this->enter($this->sipho, '1234');
        $this->getJson(route('workshop.my-jobs.parts', ['job' => $job, 'q' => 'FILTER']))->assertOk()->assertJsonPath('parts.0.number', 'FILTER-1')->assertJsonMissingPath('parts.0.price');
        $this->press('need-part', $job, ['part_id' => $this->filter->id, 'qty' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['issued', '100.00'], [$job->parts()->first()->status, $job->parts()->first()->unit_price]);
        $this->press('need-part', $job, ['text' => 'Odd bracket', 'qty' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['requested', null], [$job->parts()->latest('id')->first()->status, $job->parts()->latest('id')->first()->part_id]);

        $this->press('found', $job, [])->assertSessionHasErrors('text');
        $this->press('found', $job, ['text' => 'Shock leaks', 'photo' => UploadedFile::fake()->image('shock.jpg')])->assertSessionHasNoErrors();
        $note = JobCardNote::firstOrFail();
        Storage::disk('local')->assertExists($note->photo_path);
        $this->assertStringStartsWith("jobs/{$this->north->id}/{$job->id}/", $note->photo_path);
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->press('found', $job, ['photo' => UploadedFile::fake()->create('evil.php', 5, 'text/x-php')])->assertSessionHasErrors('photo');

        $this->get(route('workshop.notes.photo', $note))->assertForbidden(); // the tablet has no other pages
        $this->actingAs($this->owner)->get(route('workshop.notes.photo', $note))->assertOk();
        $this->get(route('workshop.jobs.show', $job))->assertInertia(fn (Assert $p) => $p->where('notes.0.open', true));
        $this->post(route('workshop.notes.handled', $note));
        $this->assertNotNull($note->fresh()->handled_at);
    }

    public function test_nothing_starts_before_the_customer_said_yes_and_an_odd_part_goes_to_the_office(): void
    {
        $this->ready();
        $this->turn('workshop.estimates', true);
        $job = $this->job();
        $this->enter($this->sipho, '1234');
        $this->get(route('workshop.my-jobs.index'))->assertInertia(fn (Assert $p) => $p->where('jobs.0.may_start', false));
        $this->press('start', $job)->assertSessionHasErrors('clock');
        $this->assertSame([0, 'allocated'], [TechnicianTimeLog::count(), $job->fresh()->status]);
        $this->press('need-part', $job, ['text' => 'Odd bracket', 'qty' => 1])->assertSessionHasNoErrors();
        $this->assertSame([0, 'Part needed: 1 × Odd bracket'], [$job->allParts()->count(), JobCardNote::first()->text]);
    }

    public function test_somebody_elses_job_another_branch_and_the_own_login(): void
    {
        $this->ready();
        $theirs = $this->job(['technician_id' => $this->thabo->id]);
        $free = $this->job(['technician_id' => null, 'status' => 'open']);
        $this->enter($this->sipho, '1234');
        $this->press('start', $theirs)->assertForbidden();
        $this->press('start', $free)->assertSessionHasNoErrors();
        $this->assertSame($this->sipho->id, $free->fresh()->technician_id);

        $this->actingAs($this->owner)->post(route('workshop.technicians.pin', $this->thabo), ['pin' => '12', 'pin_confirmation' => '12'])->assertSessionHasErrors('pin');
        $this->post(route('workshop.technicians.pin', $this->thabo), ['user_id' => $this->tablet->id])->assertSessionHasNoErrors();
        $this->post(route('workshop.technicians.pin', $this->sipho), ['user_id' => $this->tablet->id])->assertSessionHasErrors('user_id');
        $this->actingAs($this->tablet)->get(route('workshop.my-jobs.index'))->assertInertia(fn (Assert $p) => $p->where('who.name', 'Thabo')->where('own', true));

        $this->turn('workshop.clocking', false);
        $this->get(route('workshop.my-jobs.index'))->assertForbidden();
    }
}
