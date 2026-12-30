<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\GlAccount;
use App\Models\GlJournalLine;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\ArReceiptService;
use App\Services\BookTotals;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\LedgerReportService;
use App\Services\PartWords;
use App\Services\ReportService;
use App\Support\LongList;
use App\Models\GlJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/operations/speed-and-size.md: the shortcuts give the same answers as the long way. */
class SpeedTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice { setUp as office; }

    protected function setUp(): void
    {
        $this->office();
    }

    private function entry(string $day, float $amount, ?int $branch = null, string $debit = '1110', string $credit = '4100')
    {
        return app(GlPostingService::class)->post('manual', $day, 'x', [
            ['account' => $debit, 'debit' => $amount, 'credit' => 0], ['account' => $credit, 'debit' => 0, 'credit' => $amount],
        ], branch: $branch, fromSubLedger: true);
    }

    private function walkIn(): Customer
    {
        return Customer::where('is_walk_in', true)->firstOr(fn () => Customer::create(['customer_number' => 'C-0', 'name' => 'Cash', 'is_walk_in' => true]));
    }

    private function id(string $code): int
    {
        return GlAccount::where('account_code', $code)->value('id');
    }

    public function test_totals_per_day_give_the_same_figures_as_the_entries(): void
    {
        $this->travelTo('2026-12-23 10:00');
        [$a, $b] = [$this->north->id, $this->south->id];
        foreach ([['2026-10-31', 100, $a], ['2026-11-01', 20.55, $a], ['2026-11-01', 3, $b], ['2026-11-15', 7.10, null], ['2026-12-20', 50, $b], ['2026-12-22', 9, $a], ['2026-12-23', 1, $a]] as [$day, $n, $branch]) {
            $this->entry($day, $n, $branch);
        }
        $totals = app(BookTotals::class);
        $ask = function () use ($totals, $a, $b) {
            $answers = [];
            foreach ([[null, null], [null, '2026-11-01'], ['2026-11-01', '2026-11-30'], ['2026-11-02', '2026-11-14'], ['2026-11-15', null], ['2026-12-23', '2026-12-23'], ['2026-10-31', '2026-10-31'], ['2026-12-01', '2026-12-31']] as [$from, $to]) {
                foreach ([null, $a, $b] as $branch) {
                    foreach ([null, [$this->id('1110')]] as $only) {
                        $sums = $totals->sums($from, $to, $branch, $only);
                        ksort($sums);
                        $answers[] = $sums;
                    }
                }
            }

            return $answers;
        };
        $long = $ask();
        $this->assertSame(190.65, $long[0][$this->id('1110')]['debit']);

        $this->assertSame(52, $totals->build()); // 31 October … 21 December
        $this->assertSame(0, $totals->build());
        $this->assertSame($long, $ask());
        $this->assertSame([], $totals->wrong());

        // Something is posted into an old day: that day is read from the entries again, at once.
        $old = $this->entry('2026-11-01', 1000, $a);
        $this->assertNull(DB::table('gl_days')->where('day', '2026-11-01')->value('summed_at'));
        $this->assertSame(1123.55, $totals->sums(null, '2026-11-01')[$this->id('1110')]['debit']);
        $this->assertSame(1, $totals->build());
        $this->assertSame(1123.55, $totals->sums(null, '2026-11-01')[$this->id('1110')]['debit']);
        app(GlPostingService::class)->reverse($old);
        $this->assertSame(190.65, app(GlPostingService::class)->accountBalance('1110'));
        $this->assertTrue(app(LedgerReportService::class)->trialBalance('2026-11-30')['balanced']);
    }

    public function test_system_check_finds_a_wrong_total_and_takes_it_away(): void
    {
        $this->travelTo('2026-12-23 10:00');
        $this->entry('2026-12-01', 10, $this->north->id);
        app(BookTotals::class)->build();
        GlJournalLine::where('debit', '>', 0)->update(['debit' => 11]); // somebody in the database by hand
        $this->assertSame(10.0, app(GlPostingService::class)->accountBalance('1110'));

        $check = fn () => collect(app(HealthCheckRunner::class)->run()['groups']['Financial'])->firstWhere('key', 'day_totals');
        $this->assertSame('warn', $check()['status']);
        $this->assertSame(11.0, app(GlPostingService::class)->accountBalance('1110'));
        $this->assertSame('ok', $check()['status']);
    }

    public function test_balances_of_everybody_are_those_of_each(): void
    {
        [$one, $two] = [$this->customer, Customer::create(['customer_number' => 'C-10', 'type' => 'business', 'name' => 'Second', 'payment_terms_days' => 0, 'credit_limit' => 10])];
        $doc = fn (Customer $c, string $type, float $total, int $days, array $more = []) => SalesDocument::create($more + ['document_number' => uniqid(), 'document_type' => $type, 'status' => 'posted', 'customer_id' => $c->id,
            'branch_id' => $this->north->id, 'document_date' => today()->subDays($days), 'total_incl' => $total]);
        $old = $doc($one, 'invoice', 100, 100);
        $old->payments()->createMany([['method' => 'account', 'amount' => 80], ['method' => 'cash', 'amount' => 20]]);
        $doc($one, 'invoice', 50, 10)->payments()->create(['method' => 'account', 'amount' => 50]);
        $doc($two, 'invoice', 30, 1, ['status' => 'cancelled'])->payments()->create(['method' => 'account', 'amount' => 30]);
        $doc($two, 'invoice', 40, 1)->payments()->create(['method' => 'account', 'amount' => 40]);
        $doc($two, 'credit_note', 15, 0, ['credit_mode' => 'account']);
        $paid = CustomerReceipt::create(['receipt_number' => 'R1', 'customer_id' => $one->id, 'branch_id' => $this->north->id, 'receipt_date' => today(), 'method' => 'eft', 'amount' => 35, 'allocated' => 30]);
        $paid->allocations()->create(['document_id' => $old->id, 'amount' => 30]);

        $this->assertEquals([$one->id => 95.0, $two->id => 25.0], Customer::balances());
        $this->assertSame([95.0, 25.0, 0.0], [$one->arBalance(), $two->arBalance(), $this->walkIn()->arBalance()]);
        $ageing = app(ArReceiptService::class)->ageing(today()->toDateString());
        $rows = collect($ageing['rows'])->keyBy('customer_id');
        $this->assertSame([45.0, 0.0, 0.0, 50.0, 95.0], array_map(fn ($k) => $rows[$one->id][$k], ['current', 'b30', 'b60', 'b90', 'total'])); // due 70 days ago
        $this->assertSame([-15.0, 40.0, 25.0], array_map(fn ($k) => $rows[$two->id][$k], ['current', 'b30', 'total']));
        $this->assertSame(120.0, $ageing['totals']['total']);
        $this->assertSame([$two->id], collect(app(ReportService::class)->creditReview())->pluck('customer_id')->all());
    }

    public function test_day_filters_ask_the_same_as_where_date(): void
    {
        foreach (['2026-03-01 00:00:00', '2026-03-01 23:59:59', '2026-03-02 00:00:00', '2026-02-28 12:00:00'] as $i => $at) {
            User::factory()->create(['username' => "d{$i}"])->forceFill(['last_login_at' => $at])->saveQuietly();
        }
        foreach (['fromDay' => '>=', 'untilDay' => '<=', 'beforeDay' => '<', 'afterDay' => '>', 'onDay' => '='] as $new => $sign) {
            $ask = fn ($q) => $q->where('username', 'like', 'd_')->orderBy('id')->pluck('username')->all();
            $this->assertSame($ask(User::whereDate('last_login_at', $sign, '2026-03-01')), $ask(User::query()->{$new}('last_login_at', '2026-03-01')), $new);
        }
    }

    public function test_a_long_list_is_not_counted_to_its_end(): void
    {
        $rows = array_map(fn ($i) => ['customer_number' => "X{$i}", 'name' => "Name {$i}", 'created_at' => now(), 'updated_at' => now()], range(1, LongList::MOST + 30));
        foreach (array_chunk($rows, 500) as $some) {
            DB::table('customers')->insert($some);
        }
        $list = Customer::orderBy('id')->pages(25);
        $this->assertSame([25, LongList::MOST, 400, true], [count($list), $list->total(), $list->lastPage(), $list->toArray()['more']]);
        $few = Customer::where('name', 'like', 'Name 1_')->orderBy('id')->pages(4);
        $this->assertSame([4, 10, 3, false], [count($few), $few->total(), $few->lastPage(), $few->toArray()['more']]);
        $this->assertSame(0, Customer::where('name', 'nobody')->pages(4)->total());
    }

    public function test_the_words_of_a_part(): void
    {
        $words = PartWords::of('OIL FILTER - HYU I10 2.8 LH for GD-6', ['03C-115561', null, '7']);
        foreach (['oil', 'filter', 'hyu', 'i10', '28', 'lh', 'for', 'gd', '6', 'gd6', '03c115561', '5561', '61', '7'] as $word) {
            $this->assertContains($word, $words, $word);
        }
        $this->assertNotContains('1', $words);
    }

    public function test_a_very_long_account_shows_its_last_lines_with_the_right_balance(): void
    {
        $account = GlAccount::where('account_code', '1110')->first();
        $this->entry('2026-01-05', 100);
        $first = GlJournal::latest('id')->first();
        $n = 2010;
        $row = $first->getAttributes();
        unset($row['id']);
        foreach (array_chunk(range(1, $n), 500) as $some) {
            DB::table('gl_journals')->insert(array_map(fn ($i) => ['journal_number' => "L{$i}", 'journal_date' => '2026-02-01'] + $row, $some));
        }
        foreach (DB::table('gl_journals')->where('journal_number', 'like', 'L%')->pluck('id')->chunk(500) as $some) {
            DB::table('gl_journal_lines')->insert($some->map(fn ($id) => ['journal_id' => $id, 'account_id' => $account->id, 'debit' => 1, 'credit' => 0])->values()->all());
        }
        app(BookTotals::class)->forget('2026-02-01');
        $seen = app(LedgerReportService::class)->accountMovements($account, '2026-01-01', '2026-03-01');
        $this->assertCount(2000, $seen['rows']);
        $this->assertSame([0.0, 110.0, 2110.0], [$seen['opening'], $seen['before'], $seen['closing']]);
        $this->assertSame(111.0, $seen['rows'][0]['balance']);
    }
}
