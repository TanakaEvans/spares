<?php

namespace Tests\Feature;

use App\Exceptions\BooksRefusedException;
use App\Models\Budget;
use App\Models\Department;
use App\Models\FixedAsset;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\GlJournalLine;
use App\Models\GlYear;
use App\Models\StandingEntry;
use App\Services\Assets;
use App\Services\Budgets;
use App\Services\Departments;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\LedgerReportService;
use App\Services\MoneyDayWork;
use App\Services\StandingEntries;
use App\Services\YearEnd;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;
use ZipArchive;

/** Phase 18.5: departments, budgets, things we own, entries that repeat, the end of the year and the auditor (7.14). */
class FinanceDepthTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function gl(): GlPostingService
    {
        return app(GlPostingService::class);
    }

    private function kind(string $code): int
    {
        return GlAccount::where('account_code', $code)->value('id');
    }

    private function thing(array $more = [])
    {
        return $this->actingAs($this->owner)->post(route('finance.assets.store'), $more + ['name' => 'Lift', 'branch_id' => $this->north->id, 'kind' => Books::EQUIPMENT, 'bought_on' => today()->toDateString(), 'cost' => 1000, 'worth_at_end' => 100, 'months' => 7, 'entered_as' => 'owner']);
    }

    public function test_sales_and_expenses_go_to_their_department_and_the_total_is_that_of_profit_and_loss(): void
    {
        $counter = Department::create(['branch_id' => $this->north->id, 'name' => 'Counter', 'code' => 'CNT', 'status' => 'active', 'work' => 'counter']);
        $office = Department::create(['branch_id' => $this->north->id, 'name' => 'Office', 'code' => 'OFF', 'status' => 'active']);
        $elsewhere = Department::create(['branch_id' => $this->south->id, 'name' => 'Counter', 'code' => 'CNS', 'status' => 'active']);
        $this->sale($this->north, 2);
        $this->sale($this->south, 1);
        $rent = ['branch_id' => $this->north->id, 'gl_account_id' => $this->kind('6100'), 'total' => 60, 'paid_from' => 'till', 'expense_date' => today()->toDateString()];
        $this->actingAs($this->owner)->post(route('finance.expenses.store'), $rent + ['department_id' => $elsewhere->id])->assertSessionHasErrors('department_id');
        $this->post(route('finance.expenses.store'), $rent + ['department_id' => $office->id])->assertSessionHasNoErrors();

        $report = app(Departments::class)->report(today()->toDateString(), today()->toDateString(), null);
        $this->assertSame(['Counter', 'Office', ''], $report['columns']);
        $rows = collect($report['rows'])->keyBy('code');
        $this->assertEquals(['Counter' => 200.0, '' => 100.0], $rows[Books::PARTS_SALES]['amounts']);
        $this->assertEquals(80, $rows[Books::COST_OF_SALES]['amounts']['Counter']);
        $this->assertEquals(['Office' => 60.0], $rows['6100']['amounts']);
        $this->assertNull(GlJournalLine::where('account_id', $this->kind(Books::TILL))->first()->department_id); // money has none
        $result = collect($report['rows'])->sum(fn ($r) => $r['type'] === 'revenue' ? $r['total'] : -$r['total']);
        $this->assertEqualsWithDelta(app(LedgerReportService::class)->incomeStatement(today()->toDateString(), today()->toDateString())['net_profit'], $result, 0.001);

        $journal = GlJournal::where('journal_type', 'expense')->first();
        $back = $this->gl()->reverse($journal, 'Mistake', $this->owner->id);
        $this->assertSame($office->id, $back->lines()->where('account_id', $this->kind('6100'))->value('department_id'));
        $this->get(route('finance.reports.departments'))->assertOk()->assertInertia(fn ($p) => $p->component('Finance/Reports/Departments')->has('columns'));
        $counter->update(['status' => 'inactive']);
        $this->assertNull($this->sale($this->north, 1)->fresh()->journal?->lines()->whereNotNull('department_id')->first());
    }

    public function test_a_thing_we_own_is_written_off_month_by_month_to_the_cent_and_then_sold(): void
    {
        $this->thing()->assertSessionHas('success');
        $lift = FixedAsset::firstOrFail();
        $this->assertEquals(1000, $this->gl()->accountBalance(Books::EQUIPMENT));
        $this->assertSame(0, app(Assets::class)->writeOff()); // this month is not over
        $this->travelTo(now()->startOfMonth()->addMonthsNoOverflow(3)->addDays(2));
        app(MoneyDayWork::class)->morning();
        app(MoneyDayWork::class)->morning();
        $this->assertSame(3, $lift->writtenOffMonths()->count());
        $this->assertEqualsWithDelta(round(900 * 3 / 7, 2), $this->gl()->accountBalance(Books::WRITTEN_OFF), 0.001);
        $this->assertEqualsWithDelta(round(900 * 3 / 7, 2), $this->gl()->accountBalance(Books::DEPRECIATION), 0.001);
        $this->assertTrue(GlJournal::where('journal_type', 'asset')->latest('id')->first()->journal_date->isSameDay(today()->startOfMonth()->subDay()));
        $this->assertStringContainsString('"status":"ok"', json_encode(collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->firstWhere('key', 'assets_gl')));

        $this->travelTo(now()->addYear());
        app(Assets::class)->writeOff();
        $this->assertSame(7, $lift->writtenOffMonths()->count());
        $this->assertEquals(100, $lift->fresh()->worth());
        $this->post(route('finance.assets.gone', $lift), ['gone_on' => $lift->bought_on->toDateString(), 'gone_for' => 150])->assertSessionHasErrors('gone_on');
        $this->post(route('finance.assets.gone', $lift), ['gone_on' => today()->toDateString(), 'gone_for' => 150, 'vat' => 22.5])->assertSessionHasNoErrors();
        $this->assertEquals([0, 0, 50], [$this->gl()->accountBalance(Books::EQUIPMENT), $this->gl()->accountBalance(Books::WRITTEN_OFF), $this->gl()->accountBalance(Books::OTHER_INCOME)]);
        $this->post(route('finance.assets.gone', $lift), ['gone_on' => today()->toDateString()])->assertSessionHasErrors('form');
        $this->assertTrue(app(LedgerReportService::class)->trialBalance(today()->toDateString())['balanced']);
    }

    public function test_what_we_had_already_comes_in_against_opening_balances_and_a_closed_month_posts_today(): void
    {
        $this->thing(['entered_as' => 'had', 'bought_on' => today()->subYears(2)->toDateString(), 'written_off_before' => 400, 'worth_at_end' => 0, 'months' => 6])->assertSessionHas('success');
        $this->assertEquals([1000, 400], [$this->gl()->accountBalance(Books::EQUIPMENT), $this->gl()->accountBalance(Books::WRITTEN_OFF)]);
        $this->thing(['written_off_before' => 10])->assertSessionHasErrors('written_off_before');
        $this->thing(['entered_as' => 'had', 'written_off_before' => 950])->assertSessionHasErrors('worth_at_end');
        $month = $this->gl()->openPeriodFor(today());
        $this->travelTo(now()->startOfMonth()->addMonthNoOverflow()->addDays(4));
        $month->update(['status' => 'closed']);
        app(Assets::class)->writeOff();
        $this->assertTrue(GlJournal::where('journal_type', 'asset')->latest('id')->first()->journal_date->isToday());
        $this->assertEquals(500, $this->gl()->accountBalance(Books::WRITTEN_OFF));
    }

    public function test_costs_paid_ahead_bills_to_come_and_the_same_entry_each_month(): void
    {
        $this->actingAs($this->owner);
        $new = ['branch_id' => $this->north->id, 'first_month' => today()->startOfMonth()->toDateString()];
        $this->post(route('finance.standing-entries.store'), $new + ['kind' => 'ahead', 'name' => 'Insurance', 'account_id' => $this->kind('6700'), 'amount' => 100, 'months' => 3])->assertSessionHasNoErrors();
        $this->post(route('finance.standing-entries.store'), $new + ['kind' => 'to_come', 'name' => 'Electricity', 'account_id' => $this->kind('6150'), 'amount' => 40])->assertSessionHasNoErrors();
        $interest = [['account' => '6500', 'debit' => 5], ['account' => '2510', 'credit' => 5]];
        $this->post(route('finance.standing-entries.store'), $new + ['kind' => 'same', 'name' => 'Interest', 'lines' => [['account' => '6500', 'debit' => 5], ['account' => '2510', 'credit' => 4]]])->assertSessionHasErrors('lines');
        $this->post(route('finance.standing-entries.store'), $new + ['kind' => 'same', 'name' => 'Interest', 'lines' => [['account' => '6500', 'debit' => 5], ['account' => Books::DEBTORS, 'credit' => 5]]])->assertSessionHasErrors('lines');
        $this->post(route('finance.standing-entries.store'), $new + ['kind' => 'same', 'name' => 'Interest', 'lines' => $interest])->assertSessionHasNoErrors();
        $this->get(route('finance.standing-entries.index'))->assertOk()->assertInertia(fn ($p) => $p->has('entries', 3));

        $this->travelTo(now()->startOfMonth()->addMonthNoOverflow());
        app(StandingEntries::class)->work();
        app(StandingEntries::class)->work();
        $this->assertEqualsWithDelta(66.67, $this->gl()->accountBalance(Books::PREPAID), 0.001);
        $this->assertEquals([0, 0], [$this->gl()->accountBalance(Books::ACCRUED), $this->gl()->accountBalance('6150')]);
        $last = today()->subDay()->toDateString();
        $this->assertEquals(40, $this->gl()->accountBalance('6150', null, $last)); // it counted in its own month
        $this->assertEquals(5, $this->gl()->accountBalance('2510'));

        $insurance = StandingEntry::where('name', 'Insurance')->first();
        $this->post(route('finance.standing-entries.stop', $insurance))->assertSessionHas('success');
        $this->assertEquals([0, 0], [$this->gl()->accountBalance(Books::PREPAID), $this->gl()->accountBalance('6700')]); // all of it is a cost again
        $this->travelTo(now()->addMonthsNoOverflow(2));
        app(StandingEntries::class)->work();
        $this->assertEquals([0, 15], [$this->gl()->accountBalance(Books::PREPAID), $this->gl()->accountBalance('2510')]);
    }

    public function test_a_budget_is_filled_from_last_year_compared_and_kept_in_versions(): void
    {
        $this->travelTo(now()->startOfYear()->addDays(9)->addHours(9));
        $this->sale($this->north, 10);
        $this->travelTo(now()->addYear());
        $year = GlYear::findOrFail($this->gl()->openPeriodFor(today())->year_id);
        $this->actingAs($this->owner)->post(route('finance.budgets.store'), ['year_id' => $year->id, 'name' => 'First plan'])->assertSessionHasNoErrors();
        $budget = Budget::firstOrFail();
        $this->post(route('finance.budgets.fill', $budget), ['percent' => 10])->assertSessionHas('success');
        $month = today()->startOfMonth()->toDateString();
        $this->assertEquals(1100, app(Budgets::class)->amounts($budget, null)[$this->kind(Books::PARTS_SALES)][$month]);
        $this->put(route('finance.budgets.update', $budget), ['amounts' => [$this->kind('6100') => [$month => 50], $this->kind(Books::TILL) => [$month => 9]]])->assertSessionHasNoErrors();
        $this->gl()->post('manual', today(), 'Rent', [['account' => '6100', 'debit' => 80], ['account' => '2400', 'credit' => 80]], branch: $this->north->id);

        $end = today()->endOfMonth()->toDateString();
        $rent = collect(app(Budgets::class)->compare($month, $end, null)['rows'])->firstWhere('code', '6100');
        $this->assertEquals([50, 80, 30, true], [$rent['budget'], $rent['real'], $rent['difference'], $rent['over']]);
        $half = collect(app(Budgets::class)->compare($month, today()->toDateString(), null)['rows'])->firstWhere('code', '6100');
        $this->assertEqualsWithDelta(50 * today()->day / today()->daysInMonth, $half['budget'], 0.01);
        $this->get(route('finance.today'))->assertInertia(fn ($p) => $p->where('budget.over.0.by', 30)->etc());
        $this->get(route('finance.reports.budget', ['format' => 'csv']))->assertOk();

        $this->post(route('finance.budgets.store'), ['year_id' => $year->id, 'name' => 'Second plan', 'copy_id' => $budget->id])->assertSessionHasNoErrors();
        $this->assertSame('Second plan', app(Budgets::class)->inUse(today())->name);
        $this->assertSame($budget->lines()->count(), app(Budgets::class)->inUse(today())->lines()->count());
        $this->put(route('finance.budgets.update', $budget), ['amounts' => [$this->kind('6100') => [$month => 1]]])->assertStatus(422);
    }

    public function test_a_new_year_starts_at_nothing_and_a_closed_year_stays_closed(): void
    {
        $this->sale($this->north, 5);
        $year = GlYear::findOrFail($this->gl()->openPeriodFor(today())->year_id);
        $last = $year->end_date->toDateString();
        $before = app(LedgerReportService::class)->trialBalance($last);
        $this->travelTo($year->end_date->copy()->addDays(10)->addHours(9));
        $this->sale($this->north, 1);
        $now = app(LedgerReportService::class)->trialBalance(today()->toDateString());
        $rows = collect($now['rows'])->keyBy('account_code');
        $this->assertTrue($now['balanced']);
        $this->assertEquals([100, 300], [$rows[Books::PARTS_SALES]['credit'], $rows[Books::RETAINED]['credit']]);
        $sheet = app(LedgerReportService::class)->balanceSheet(today()->toDateString());
        $this->assertEquals([60, true], [$sheet['retained_current_year'], $sheet['balanced']]);

        $this->actingAs($this->owner)->post(route('finance.periods.close-year', $year))->assertSessionHasErrors('action');
        $year->periods()->update(['status' => 'closed']);
        $this->post(route('finance.periods.close-year', $year))->assertSessionHasNoErrors();
        $this->assertEquals([300, 'closed', 0], [$year->fresh()->result, $year->fresh()->status, $year->periods()->where('status', '!=', 'locked')->count()]);
        $this->assertEquals($before['rows'], $year->fresh()->figures['rows']);
        $this->post(route('finance.periods.transition', $year->periods()->first()), ['action' => 'reopen'])->assertSessionHasErrors('action');
        $this->expectException(BooksRefusedException::class);
        app(YearEnd::class)->close($year, $this->owner);
    }

    public function test_the_pack_for_the_auditor_can_be_checked(): void
    {
        $sale = $this->sale($this->north, 1);
        $this->thing();
        $answer = $this->get(route('finance.accountant.download.audit', ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()]))->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($answer->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString($sale->document_number, $zip->getFromName('10 Every line with its document.csv'));
        $this->assertStringContainsString($sale->document_number, $zip->getFromName('11 Documents.csv'));
        $this->assertStringContainsString('Lift', $zip->getFromName('14 Things we own.csv'));
        foreach (array_filter(explode("\n", $zip->getFromName('checksums.txt'))) as $line) {
            [$sum, $name] = explode('  ', $line, 2);
            $this->assertSame($sum, hash('sha256', $zip->getFromName($name)), $name);
        }
        $this->assertGreaterThan(15, $zip->numFiles);
        $zip->close();
        $this->actingAs($this->person('Cashier'))->get(route('finance.accountant.download.audit', ['from' => today()->toDateString(), 'to' => today()->toDateString()]))->assertForbidden();
        $this->assertSame([], glob(storage_path('app/private/audit-pack-*'), GLOB_ONLYDIR));
    }

    public function test_every_part_is_a_switch(): void
    {
        foreach (['money.departments' => 'finance.reports.departments', 'money.budgets' => 'finance.budgets.index', 'money.assets' => 'finance.assets.index', 'money.standing_entries' => 'finance.standing-entries.index'] as $switch => $route) {
            $this->actingAs($this->owner)->get(route($route))->assertOk();
            $this->setSetting("feature.{$switch}", false);
            $this->assertNotSame(200, $this->get(route($route))->getStatusCode(), $route);
        }
        $this->get(route('finance.expenses.create'))->assertInertia(fn ($p) => $p->where('departments', []));
    }
}
