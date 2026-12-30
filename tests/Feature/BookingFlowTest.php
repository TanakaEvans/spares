<?php

namespace Tests\Feature;

use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\JobCardEstimate;
use App\Models\NotificationRoute;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\Technician;
use App\Models\User;
use App\Services\BookingService;
use App\Services\CarHistoryService;
use App\Services\FeatureService;
use App\Services\JobPartsService;
use App\Services\LateJobs;
use App\Services\ReorderService;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Bookings and the board: a booked car keeps its parts, and nothing leaves the shelf before the work starts. */
class BookingFlowTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private CustomerVehicle $car;

    private function ready(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        (new NumberSequenceSeeder)->run();
        $this->actingAs($this->owner);
        $this->car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'BOOK 1 L']);
        Technician::create(['name' => 'Sipho', 'branch_id' => $this->north->id, 'is_active' => true]);
    }

    private function book(array $with = []): TestResponse
    {
        return $this->from(route('workshop.bookings.create'))->post(route('workshop.bookings.store'), $with + ['vehicle_id' => $this->car->id, 'drop_off_at' => now()->addDay()->format('Y-m-d').'T08:00', 'estimated_hours' => 2, 'reported_fault' => 'Brakes squeak']);
    }

    private function kept(int $part): float
    {
        return (float) StockLevel::where('part_id', $part)->where('branch_id', $this->north->id)->value('qty_reserved');
    }

    private function onHand(int $part): float
    {
        return (float) StockLevel::where('part_id', $part)->where('branch_id', $this->north->id)->value('qty_on_hand');
    }

    public function test_a_kit_is_kept_aside_then_the_car_comes_and_the_work_starts(): void
    {
        $this->ready();
        $this->stockIntoBooks();
        $had = $this->onHand($this->filter->id);
        $this->book(['kit' => ['kit_id' => $this->kit->id, 'qty' => 1]])->assertSessionHasNoErrors()->assertSessionHas('success');

        $job = JobCard::firstOrFail();
        $this->assertSame(['booked', $this->customer->id, '2.00'], [$job->status, $job->customer_id, $job->estimated_hours]);
        $this->assertSame([$had, 1.0], [$this->onHand($this->filter->id), $this->kept($this->filter->id)]);

        $this->get(route('workshop.bookings.index', ['day' => now()->addDay()->toDateString()]))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('bookings', 1)->where('bookings.0.car', 'BOOK 1 L')->where('bookings.0.kits', ['Service'])->where('bookings.0.parts_missing', 0)->has('tomorrow', 1));
        // It is not a job yet: not on the list, not a visit, and the storeroom has nothing to do for it.
        $this->get(route('workshop.jobs.index'))->assertInertia(fn (Assert $p) => $p->has('jobs.data', 0));
        $this->assertSame([], app(CarHistoryService::class)->timeline($this->car));
        $this->assertCount(0, app(JobPartsService::class)->queue());
        // Nothing can be handed over before the car is here.
        $this->post(route('workshop.jobs.parts.issue', [$job, $job->parts->first()]))->assertSessionHasErrors('part');
        $this->assertSame($had, $this->onHand($this->filter->id));

        $this->travel(1)->days();
        $this->post(route('workshop.bookings.here', $job))->assertRedirect(route('workshop.jobs.show', $job));
        $this->assertNotNull($job->fresh()->arrived_at);
        $this->get(route('workshop.jobs.show', $job))->assertOk();
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertSame([$had - 1, 0.0], [$this->onHand($this->filter->id), $this->kept($this->filter->id)]);
        $this->assertSame(['issued'], $job->fresh()->parts->pluck('status')->unique()->values()->all());
        $this->assertBooksAgree();
    }

    public function test_cancelled_and_not_come_free_the_parts_and_are_counted(): void
    {
        $this->ready();
        $this->book(['kit' => ['kit_id' => $this->kit->id]]);
        $first = JobCard::firstOrFail();
        $this->post(route('workshop.jobs.transition', $first), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->kept($this->filter->id));

        $this->book(['kit' => ['kit_id' => $this->kit->id]]);
        $second = JobCard::latest('id')->first();
        $this->post(route('workshop.bookings.no-show', $second))->assertSessionHasErrors('booking'); // tomorrow is not over
        $this->travel(2)->days();
        $this->get(route('workshop.bookings.index'))->assertInertia(fn (Assert $p) => $p->has('forgotten', 1)->has('bookings', 0));
        $this->post(route('workshop.bookings.no-show', $second))->assertSessionHasNoErrors();
        $this->assertSame(['no_show', 0.0], [$second->fresh()->status, $this->kept($this->filter->id)]);
        $this->post(route('workshop.bookings.here', $second))->assertSessionHasErrors('booking');

        $this->book();
        $this->get(route('workshop.bookings.index', ['day' => now()->addDay()->toDateString()]))->assertInertia(fn (Assert $p) => $p->where('bookings.0.missed', 1)->has('forgotten', 0));
        $this->assertTrue($this->customer->fresh()->exists);
    }

    public function test_what_is_missing_is_ordered_for_the_day_of_the_booking(): void
    {
        $this->ready();
        $have = $this->onHand($this->filter->id);
        $this->book(['kit' => ['kit_id' => $this->kit->id, 'qty' => $have + 1]])->assertSessionHasNoErrors();
        $line = JobCard::firstOrFail()->parts()->where('part_id', $this->filter->id)->firstOrFail();
        $this->assertSame(['wanted', $have], [$line->status, (float) $line->qty_kept]);
        $row = app(ReorderService::class)->forJobs()->firstWhere('job_part_id', $line->id);
        $this->assertSame([1.0, now()->addDay()->toDateString()], [(float) $row['suggested_qty'], $row['promised_at']]);
        $this->get(route('workshop.parts.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('lines.0.booked', true));
    }

    public function test_booking_a_kit_is_a_yes_to_that_kit_only(): void
    {
        $this->ready();
        $this->setSetting('feature.workshop.estimates', true);
        $this->book(['kit' => ['kit_id' => $this->kit->id]]);
        $job = JobCard::firstOrFail();
        $this->post(route('workshop.bookings.here', $job));
        $this->assertSame('approved', $job->fresh()->status);
        $this->post(route('workshop.jobs.transition', $job), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.labour.store', $job), ['description' => 'New discs', 'hours' => 1, 'rate' => 500])->assertSessionHasNoErrors();
        $this->assertSame('extra', JobCardEstimate::where('job_card_id', $job->id)->firstOrFail()->kind);

        // Without a kit there is no price yet, so the customer is asked as always.
        $this->book();
        $plain = JobCard::latest('id')->first();
        $this->post(route('workshop.bookings.here', $plain));
        $this->assertSame('open', $plain->fresh()->status);
        $this->post(route('workshop.jobs.transition', $plain), ['status' => 'in_progress'])->assertSessionHasErrors('status');
    }

    public function test_a_day_gets_full_and_a_day_that_is_over_is_refused(): void
    {
        $this->ready();
        $this->assertSame(6.4, app(BookingService::class)->hoursADay($this->north->id)); // one mechanic, 8 hours, 80%
        $this->book(['estimated_hours' => 6])->assertSessionHas('success');
        $this->book(['estimated_hours' => 1])->assertSessionHas('warning');
        $day = collect(app(BookingService::class)->week(today(), $this->north->id))->firstWhere('day', now()->addDay()->toDateString());
        $this->assertSame([2, 7.0, 6.4], [$day['cars'], $day['hours'], $day['room']]);

        $this->book(['drop_off_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('drop_off_at');
        $this->book(['promised_at' => now()->format('Y-m-d\TH:i')])->assertSessionHasErrors('promised_at');
        $this->book(['reported_fault' => ''])->assertSessionHasErrors('reported_fault');
        $this->assertSame(2, JobCard::count());
    }

    public function test_tomorrows_customers_are_reminded_once_for_each_day(): void
    {
        $this->ready();
        $this->customer->update(['phone' => '0821234567']);
        $this->book();
        $job = JobCard::firstOrFail();
        $words = app(BookingService::class)->reminder($job);
        $this->assertStringContainsString('BOOK 1 L tomorrow at 08:00 for: Brakes squeak', $words);
        $this->get(route('workshop.bookings.index'))->assertInertia(fn (Assert $p) => $p->where('tomorrow.0.whatsapp', fn ($url) => str_contains((string) $url, '27821234567'))->where('tomorrow.0.reminded', false));
        $this->post(route('workshop.bookings.reminded', $job))->assertSessionHasNoErrors();
        $this->assertNotNull($job->fresh()->reminded_at);

        $this->patch(route('workshop.bookings.update', $job), ['drop_off_at' => now()->addDays(3)->format('Y-m-d').'T10:00'])->assertSessionHasNoErrors();
        $this->assertNull($job->fresh()->reminded_at);
    }

    public function test_the_board_shows_what_will_be_late_and_says_so_once(): void
    {
        $this->ready();
        $make = fn (string $status, $promised) => JobCard::create(['job_number' => 'J'.JobCard::count(), 'branch_id' => $this->north->id, 'customer_id' => $this->customer->id, 'vehicle_id' => $this->car->id, 'status' => $status, 'promised_at' => $promised, 'opened_by' => $this->owner->id]);
        $late = $make('in_progress', now()->subHour());
        $make('in_progress', now()->addMinutes(20));
        $make('in_progress', now()->addHours(5));
        $make('completed', now()->subHour());
        $make('open', null);
        $this->book(['drop_off_at' => now()->setTime(14, 0)->format('Y-m-d\TH:i')]);
        $this->book();

        $this->get(route('workshop.board', ['wall' => 1]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('wall', true)
            ->where('board.working', fn ($c) => collect($c)->pluck('light')->all() === ['late', 'soon', 'ok'])
            ->where('board.ready.0.light', null)->has('board.to_start', 1)->has('board.booked', 1)->has('board.parts', 0)->missing('board.checking')->has('mechanics', 1));

        $this->assertCount(2, app(LateJobs::class)->warn());
        $this->assertCount(0, app(LateJobs::class)->warn());
        $this->assertSame(2, $this->owner->notifications()->count());
        $this->assertStringContainsString('BOOK 1 L', $this->owner->notifications()->get()->pluck('data')->toJson());

        // Somebody was chosen for these messages: they hear it, and not the opener too.
        $boss = User::factory()->create(['status' => 'active']);
        NotificationRoute::create(['event_key' => 'workshop.job_running_late', 'recipient_type' => 'user', 'recipient_id' => $boss->id, 'channel' => 'bell']);
        $late->update(['late_told_at' => null]);
        $this->artisan('workshop:work')->assertSuccessful();
        $this->assertSame([2, 1], [$this->owner->notifications()->count(), $boss->notifications()->count()]);
    }

    public function test_who_may_book_and_switching_bookings_off(): void
    {
        $this->ready();
        $this->book();
        $this->assertNotSame([], app(FeatureService::class)->unfinished('workshop.bookings'));
        $this->post(route('workshop.jobs.transition', JobCard::firstOrFail()), ['status' => 'cancelled']);
        $this->assertSame([], app(FeatureService::class)->unfinished('workshop.bookings'));

        $this->turn('workshop.bookings', false);
        $this->get(route('workshop.bookings.index'))->assertForbidden();
        $this->get(route('workshop.board'))->assertOk();
        $this->turn('workshop.bookings', true);

        $this->actingAs(User::factory()->create(['password_changed_at' => now()]));
        $this->get(route('workshop.bookings.index'))->assertForbidden();
        $this->book()->assertForbidden();
    }
}
