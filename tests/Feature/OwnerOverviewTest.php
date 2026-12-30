<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\LedgerReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** The first screen agrees with the books, for every branch and in total. */
class OwnerOverviewTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    public function test_figures_agree_with_the_books_and_add_up(): void
    {
        $this->sale($this->north, 2);
        $this->sale($this->north, 1, 'account')->update(['document_date' => today()]);
        $this->sale($this->south, 3);

        $this->actingAs($this->owner)->get(route('my-business.overview'))->assertOk()->assertInertia(function ($p) {
            $props = $p->toArray()['props'];
            $total = $props['total'];
            foreach (['sales', 'profit', 'money_in', 'owed'] as $key) {
                $this->assertEqualsWithDelta($total[$key], collect($props['branches'])->sum($key), 0.01, $key);
            }
            $books = app(LedgerReportService::class)->incomeStatement(today()->toDateString(), today()->toDateString());
            $this->assertEqualsWithDelta($books['total_revenue'] - collect($books['expenses'])->where('category', 'cogs')->sum('amount'), $total['profit'], 0.01);
            $this->assertEqualsWithDelta(360, $total['profit'], 0.01);   // 6 × (100 − 40)
            $this->assertEqualsWithDelta(575, $total['money_in'], 0.01); // 5 paid now, with VAT
            $this->assertEqualsWithDelta(115, $total['owed'], 0.01);

            return $p->component('MyBusiness/Overview');
        });
    }

    public function test_a_late_invoice_shows_at_its_branch(): void
    {
        $this->sale($this->south, 1, 'account')->update(['document_date' => today()->subDays(40)]);
        $this->actingAs($this->owner)->get(route('my-business.overview', ['period' => 'month']))->assertInertia(fn ($p) => $p->where('total.late', 115)->where('branches.0.late', 0)->where('branches.1.late', 115));
    }

    public function test_a_branch_manager_sees_only_their_branch(): void
    {
        $this->sale($this->north, 4);
        $this->actingAs($this->person('Branch manager', $this->south))->get(route('my-business.overview'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('branches', 1)->where('branches.0.name', 'South shop')->where('total.sales', 0));
    }

    public function test_a_cashier_cannot_open_it(): void
    {
        $this->actingAs($this->person('Cashier'))->get(route('my-business.overview'))->assertForbidden();
    }

    public function test_first_steps_know_what_is_done(): void
    {
        $this->actingAs($this->owner)->get(route('my-business.setup'))->assertOk()->assertInertia(fn ($p) => $p->has('steps', 7)->where('steps.2.done', true));
        $this->post(route('my-business.setup.later'), ['key' => 'what', 'later' => true]);
        $this->get(route('my-business.setup'))->assertInertia(fn ($p) => $p->where('steps.1.later', ! Setting::where('key', 'business.type')->exists()));
    }
}
