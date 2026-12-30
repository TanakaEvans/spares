<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\JobCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/**
 * The small numbers on menu entries that are queues (MenuCounts, shared as
 * `navCounts`): how many wait for a person, only on screens this person may open.
 */
class MenuCountsTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    public function test_nothing_waiting_means_no_numbers(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('navCounts', []));
    }

    public function test_unseen_alerts_and_waiting_cars_are_counted(): void
    {
        Alert::create(['kind' => 'short', 'once' => 'short-1', 'branch_id' => $this->north->id, 'message' => 'Money missing at the till']);
        Alert::create(['kind' => 'refund', 'once' => 'refund-1', 'branch_id' => $this->north->id, 'message' => 'Large refund']);
        Alert::create(['kind' => 'refund', 'once' => 'refund-2', 'branch_id' => $this->north->id, 'message' => 'Seen already', 'seen_at' => now(), 'seen_by' => $this->owner->id]);
        JobCard::create(['job_number' => 'JQ-1', 'branch_id' => $this->north->id, 'customer_id' => $this->customer->id, 'status' => 'quality_check', 'opened_by' => $this->owner->id]);

        // The route names hold dots, so compare the whole list, not a dotted path.
        $this->actingAs($this->owner)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('navCounts', ['my-business.alerts.index' => 2, 'workshop.quality' => 1]));
    }

    public function test_somebody_who_may_not_open_the_screen_gets_no_number_for_it(): void
    {
        Alert::create(['kind' => 'short', 'once' => 'short-1', 'branch_id' => $this->north->id, 'message' => 'Money missing at the till']);

        $this->actingAs($this->person('Cashier'))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('navCounts', []));
    }
}
