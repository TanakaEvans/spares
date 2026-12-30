<?php

namespace Tests\Feature;

use App\Exceptions\NoOpenPeriodException;
use App\Models\Customer;
use App\Models\GlYear;
use App\Models\SalesDocument;
use App\Services\GlPostingService;
use App\Services\LedgerReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** On 1 January the till must simply go on. */
class NewYearTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function sell(): void
    {
        $this->actingAs($this->owner)->post(route('sales.pos.store'), ['customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115]]])->assertSessionHas('pos_sale');
    }

    public function test_the_first_sale_of_a_new_year_opens_that_year_once(): void
    {
        $this->sell();
        $this->travelTo(now()->addYear()->startOfYear()->addHours(8));
        $this->sell();
        $this->sell();

        $year = GlYear::orderByDesc('end_date')->first();
        $this->assertSame([2, 'FY'.now()->year, now()->endOfYear()->toDateString(), 12], [GlYear::count(), $year->name, $year->end_date->toDateString(), $year->periods()->count()]);
        $this->assertSame(['Feb '.now()->year, now()->startOfYear()->addMonth()->endOfMonth()->toDateString()], [($p = $year->periods()->where('period_number', 2)->sole())->name, $p->end_date->toDateString()]);
        $this->assertSame(3, SalesDocument::count());
        $reports = app(LedgerReportService::class);
        $this->assertTrue($reports->trialBalance(now())['balanced']);
        $this->assertTrue($reports->balanceSheet(now())['balanced']);
    }

    public function test_a_shop_that_was_shut_for_two_years_can_start_again_and_a_wrong_date_makes_nothing(): void
    {
        $this->travelTo(now()->addYears(2)->startOfYear()->addMonths(3));
        $this->sell();
        $this->assertSame(3, GlYear::count());
        $this->expectException(NoOpenPeriodException::class);
        app(GlPostingService::class)->openPeriodFor(Carbon::now()->addYears(3));
    }
}
