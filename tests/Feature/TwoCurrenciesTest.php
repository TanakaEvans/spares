<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Exceptions\InsufficientCashException;
use App\Exceptions\PaymentRefusedException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\GlAccount;
use App\Models\Part;
use App\Models\PayWay;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ApPaymentService;
use App\Services\ArReceiptService;
use App\Services\CashMovementService;
use App\Services\CashPlaces;
use App\Services\CashupService;
use App\Services\CountryService;
use App\Services\CurrencyService;
use App\Services\DocumentIdentityService;
use App\Services\ForeignMoneyService;
use App\Services\GlPostingService;
use App\Services\LaybyService;
use App\Services\LedgerReportService;
use App\Services\PayWayService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\StockLedgerService;
use App\Support\Books;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Two currencies and ways to pay (docs/tasks/23, Phase 21): a shop with books in US dollars that also takes ZiG and EcoCash. */
class TwoCurrenciesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Customer $walkIn;

    private Part $part;

    private User $boss;

    private PayWayService $ways;

    protected function setUp(): void
    {
        parent::setUp();
        config(['setup.company.country' => 'Zimbabwe']);
        Company::create(['name' => 'Test Spares', 'country' => 'Zimbabwe']);
        app(CountryService::class)->forget();
        foreach ([ChartOfAccountsSeeder::class, FinancialPeriodSeeder::class, NumberSequenceSeeder::class, CurrencySeeder::class] as $seeder) {
            (new $seeder)->run();
        }
        $this->branch = Branch::factory()->create();
        $list = PriceList::create(['name' => 'Retail', 'type' => 'retail', 'is_default' => true]);
        $this->walkIn = Customer::create(['customer_number' => 'WALK-IN', 'type' => 'cash', 'name' => 'Cash Customer', 'is_walk_in' => true, 'price_list_id' => $list->id, 'credit_limit' => 0]);
        $this->part = Part::factory()->create();
        app(StockLedgerService::class)->post($this->part->id, $this->branch, 'OPENING_BALANCE', 500, 0.50, 'Test', 1);
        PriceListItem::create(['price_list_id' => $list->id, 'part_id' => $this->part->id, 'price' => 1]);
        $this->boss = User::factory()->create(['password_changed_at' => now()]);
        $this->boss->roles()->attach(Role::firstOrCreate(['name' => 'Superuser'], ['description' => 'All']));
        $this->ways = app(PayWayService::class);
        $this->ways->startWith();
    }

    private function rate(float $sell, ?string $date = null): void
    {
        app(CurrencyService::class)->captureRate('ZWG', $sell, $sell, $date ?? now()->toDateString());
    }

    private function way(string $code): PayWay
    {
        return PayWay::where('code', $code)->with('account')->firstOrFail();
    }

    /** A sale of exactly `$total` US dollars. */
    private function sell(float $total, array $payments, ?Customer $to = null): SalesDocument
    {
        $qty = 10;
        $rate = app(PricingService::class)->rateFor($this->part->id);
        $made = app(SalesPostingService::class)->postInvoice($to ?? $this->walkIn, $this->branch->id, [['part_id' => $this->part->id, 'qty' => $qty, 'unit_price' => round($total / (1 + $rate / 100) / $qty, 6)]], $payments, $this->boss->id);
        $this->assertEqualsWithDelta($total, (float) $made->total_incl, 0.001);

        return $made->load('payments.way', 'lines');
    }

    private function zig(float $usd, float $fc, array $more = []): array
    {
        return ['method' => 'cash', 'way' => $this->way('cash_zwg')->id, 'amount' => $usd, 'amount_fc' => $fc] + $more;
    }

    private function worth(string|GlAccount $account): float
    {
        return round(app(GlPostingService::class)->accountBalance($account, $this->branch->id), 2);
    }

    private function notes(string $code = 'cash_zwg'): float
    {
        return app(GlPostingService::class)->foreignBalance($this->way($code)->account, $this->branch->id);
    }

    private function balanced(): void
    {
        $this->assertTrue(app(LedgerReportService::class)->trialBalance(now()->toDateString())['balanced']);
        $sums = DB::table('gl_journal_lines')->selectRaw('journal_id, SUM(debit) d, SUM(credit) c')->groupBy('journal_id')->get();
        $sums->each(fn ($s) => $this->assertEqualsWithDelta((float) $s->d, (float) $s->c, 0.001));
    }

    public function test_a_new_shop_in_zimbabwe_starts_with_its_ways_to_pay_and_each_has_its_own_place(): void
    {
        $this->assertSame(['cash_zwg', 'ecocash_usd', 'ecocash_zwg', 'card_zwg'], PayWay::orderBy('id')->pluck('code')->all());
        $this->assertCount(4, PayWay::pluck('gl_account_id')->unique());
        $this->assertSame('ZWG', $this->way('cash_zwg')->account->currency);
        $this->assertNull($this->way('ecocash_usd')->account->currency);
        $this->ways->startWith();
        $this->assertSame(4, PayWay::count());
        $this->assertSame('MobileWallet', $this->ways->fiscalType($this->way('ecocash_usd'), 'eft'));
    }

    public function test_a_sale_in_zig_keeps_the_price_in_dollars_and_counts_the_notes(): void
    {
        $this->rate(25);
        $sale = $this->sell(46, [$this->zig(46, 1150, ['tendered' => 1200])]);

        $this->assertSame(['ZWG', 25.0], [$sale->currency, (float) $sale->exchange_rate]);
        $this->assertSame(50.0, (float) $sale->payments[0]->change_given);
        $this->assertSame(1150.0, $this->notes());
        $this->assertSame(46.0, $this->worth($this->way('cash_zwg')->account));
        $this->assertSame(0.0, $this->worth(Books::TILL));
        $this->balanced();
    }

    public function test_change_in_dollars_comes_out_of_the_dollar_till(): void
    {
        $this->rate(25);
        $this->sell(50, [['method' => 'cash', 'amount' => 50, 'tendered' => 50]]);
        $sale = $this->sell(46, [$this->zig(46, 1150, ['tendered' => 1200, 'change_in_base' => true])]);

        $this->assertSame(['amount' => 2.0, 'symbol' => null], $sale->payments[0]->change());
        $this->assertSame(1200.0, $this->notes());
        $this->assertSame(48.0, $this->worth(Books::TILL));
        $this->assertSame(48.0, $this->worth($this->way('cash_zwg')->account));
        $this->balanced();
    }

    public function test_a_lay_by_paid_in_zig_and_ecocash_goes_back_the_same_way(): void
    {
        $this->rate(25);
        $laybys = app(LaybyService::class);
        $anna = Customer::create(['customer_number' => 'C1', 'type' => 'cash', 'name' => 'Anna', 'credit_limit' => 0]);
        $rate = app(PricingService::class)->rateFor($this->part->id);
        $open = fn () => $laybys->open($anna, $this->branch->id, [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => round(40 / (1 + $rate / 100), 2)]], [$this->zig(20, 500)], null, $this->boss->id);
        $phone = ['method' => 'eft', 'way' => $this->way('ecocash_usd')->id, 'amount' => 20, 'reference' => 'MP1'];

        $first = $open();
        $laybys->pay($first, [$phone], $this->boss->id);
        $this->assertSame([500.0, 20.0, 40.0], [$this->notes(), $this->worth($this->way('ecocash_usd')->account), $this->worth(Books::LAYBY_DEPOSITS)]);
        $this->assertSame(40.0, (float) $laybys->handOver($first, $this->boss->id)->total_incl);
        $this->assertSame([500.0, 0.0], [$this->notes(), $this->worth(Books::LAYBY_DEPOSITS)]);

        $second = $open();
        $laybys->pay($second, [$phone], $this->boss->id);
        $laybys->cancel($second, 5, $this->boss->id); // the phone money whole, 15 of the 20 in ZiG
        $this->assertSame([625.0, 20.0, 0.0], [$this->notes(), $this->worth($this->way('ecocash_usd')->account), $this->worth(Books::LAYBY_DEPOSITS)]);
        $this->balanced();
        $day = app(CashupService::class)->forDay(now()->toDateString(), $this->branch->id);
        $this->assertSame([625.0, 20.0], [(float) collect($day['by_way'])->firstWhere('id', $this->way('cash_zwg')->id)['taken'], (float) collect($day['by_way'])->firstWhere('id', $this->way('ecocash_usd')->id)['taken']]);
    }

    public function test_part_in_dollars_part_in_zig_part_on_the_phone(): void
    {
        $this->rate(26.5);
        $sale = $this->sell(46, [['method' => 'cash', 'amount' => 20, 'tendered' => 20], $this->zig(16, 424), ['method' => 'eft', 'way' => $this->way('ecocash_usd')->id, 'amount' => 10, 'reference' => 'MP1']]);

        $this->assertNull($sale->currency, 'a mixed sale is in the currency of the books');
        $this->assertSame([20.0, 424.0, 10.0], [$this->worth(Books::TILL), $this->notes(), $this->worth($this->way('ecocash_usd')->account)]);
        $this->balanced();
    }

    public function test_the_server_refuses_what_does_not_add_up(): void
    {
        $this->rate(25);
        foreach ([
            [$this->zig(46, 1100)], // the rate changed while the window was open
            [$this->zig(46, 1150, ['tendered' => 1000])],
            [['method' => 'eft', 'way' => $this->way('ecocash_usd')->id, 'amount' => 46]], // no reference
            [['method' => 'eft', 'way' => 9999, 'amount' => 46]],
        ] as $payments) {
            try {
                $this->sell(46, $payments);
                $this->fail('Should have been refused.');
            } catch (PaymentRefusedException $e) {
                $this->assertNotSame('', $e->userMessage());
            }
        }
        $this->assertSame(0, SalesDocument::count());
    }

    public function test_without_a_rate_of_today_it_warns_or_stops_as_the_shop_chose(): void
    {
        $this->assertNotNull($this->ways->rateState('ZWG', $this->branch->id)['blocked'], 'no rate at all: nothing to work with');
        $this->rate(25, now()->subDay()->toDateString());
        $state = $this->ways->rateState('ZWG', $this->branch->id);
        $this->assertSame([25.0, true, null], [$state['rate'], $state['old'], $state['blocked']]);
        $this->assertSame(['ZiG'], $this->ways->withoutTodaysRate());
        $this->sell(46, [$this->zig(46, 1150)]);

        $this->setSetting('currency.block_sales_without_daily_rate', true);
        $this->sell(46, [['method' => 'cash', 'amount' => 46, 'tendered' => 46]]); // dollars always go on
        $this->expectException(PaymentRefusedException::class);
        $this->sell(46, [$this->zig(46, 1150)]);
    }

    public function test_cash_is_rounded_to_the_smallest_coin_and_the_books_say_so(): void
    {
        $this->setSetting('currency.cash_rounding_step', 0.50);
        $sale = $this->sell(46.20, [['method' => 'cash', 'amount' => 46.20, 'tendered' => 50]]);

        $this->assertSame([-0.20, 4.0], [(float) $sale->payments[0]->rounding, (float) $sale->payments[0]->change_given]);
        $this->assertSame(46.0, $this->worth(Books::TILL));
        $this->assertEqualsWithDelta(0.20, $this->worth(Books::TILL_DIFFERENCE), 0.001);
        $this->sell(46.20, [['method' => 'card', 'amount' => 46.20]]);
        $this->assertSame(46.20, $this->worth(Books::BANK), 'a card pays the exact cents');
        $this->balanced();
    }

    public function test_a_new_rate_changes_the_worth_of_what_we_hold(): void
    {
        $this->rate(25);
        $this->sell(40, [$this->zig(40, 1000)]);
        $this->rate(32);

        $this->assertSame(-8.75, app(ForeignMoneyService::class)->revalue('ZWG'));
        $this->assertSame(0.0, app(ForeignMoneyService::class)->revalue('ZWG'), 'a second time changes nothing');
        $this->assertSame([1000.0, 31.25, 8.75], [$this->notes(), $this->worth($this->way('cash_zwg')->account), $this->worth(Books::EXCHANGE)]);
        $this->balanced();
    }

    public function test_a_return_gives_back_the_zig_of_the_sale(): void
    {
        $this->rate(25);
        $sale = $this->sell(40, [$this->zig(40, 1000)]);
        $this->sell(40, [$this->zig(40, 1000)]);
        $this->rate(32);
        app(ForeignMoneyService::class)->revalue('ZWG');
        $credit = app(SalesPostingService::class)->postCreditNote($sale, [['line_id' => $sale->lines[0]->id, 'qty' => 10, 'restock' => true]], 'refund_cash', 'Wrong part', $this->boss->id);

        $this->assertSame(['ZWG', 25.0], [$credit->currency, (float) $credit->exchange_rate]);
        $this->assertSame(1000.0, $this->notes());
        $this->assertSame(31.25, $this->worth($this->way('cash_zwg')->account));
        $this->balanced();
    }

    public function test_a_debt_paid_in_zig_and_a_supplier_paid_in_zig(): void
    {
        $this->rate(25);
        $owes = Customer::create(['customer_number' => 'C1', 'type' => 'account', 'name' => 'Garage', 'price_list_id' => PriceList::first()->id, 'credit_limit' => 1000]);
        $sale = $this->sell(46, [['method' => 'account', 'amount' => 46]], $owes);
        $receipt = app(ArReceiptService::class)->postReceipt($owes, $this->branch->id, 'cash', 46, [['document_id' => $sale->id, 'amount' => 46]], null, null, $this->boss->id, ['way' => $this->way('cash_zwg')->id, 'amount_fc' => 1150]);

        $this->assertSame([0.0, 1150.0, 'Cash ZiG'], [$owes->arBalance(), $this->notes(), $receipt->says()]);

        $supplier = Supplier::create(['supplier_number' => 'S1', 'name' => 'Wholesaler', 'is_active' => true]);
        app(ApPaymentService::class)->postPayment($supplier, $this->branch->id, 'cash', 6, paidWith: ['way' => $this->way('cash_zwg')->id, 'amount_fc' => 150]);
        $this->assertSame([1000.0, 40.0], [$this->notes(), $this->worth($this->way('cash_zwg')->account)]);
        $this->balanced();

        $this->expectException(InsufficientCashException::class);
        app(ApPaymentService::class)->postPayment($supplier, $this->branch->id, 'cash', 400, paidWith: ['way' => $this->way('cash_zwg')->id, 'amount_fc' => 10000]);
    }

    public function test_count_change_and_bank_the_zig_and_undo_it(): void
    {
        $this->rate(25);
        $this->ways->switchOn('eft_zwg');
        $this->sell(80, [$this->zig(80, 2000)]);
        [$money, $till] = [app(ForeignMoneyService::class), $this->way('cash_zwg')->account];

        $count = $money->count($till, $this->branch->id, 1950, $this->boss);
        $this->assertSame([2000.0, 1950.0, 1950.0], [(float) $count->expected, (float) $count->counted, $this->notes()]);
        $this->assertSame(2.0, $this->worth(Books::TILL_DIFFERENCE));

        $swap = $money->move($till, GlAccount::where('account_code', Books::TILL)->first(), $this->branch->id, 1000, 38, $this->boss);
        $this->assertSame([950.0, 38.0, 2.0], [$this->notes(), $this->worth(Books::TILL), $this->worth(Books::EXCHANGE)]);

        $money->move($till, $this->way('eft_zwg')->account, $this->branch->id, 500, null, $this->boss, 'S1');
        $this->assertSame([450.0, 500.0], [$this->notes(), $this->notes('eft_zwg')]);

        app(CashMovementService::class)->cancel($swap->fresh(), $this->boss);
        $this->assertSame([1450.0, 0.0, 0.0], [$this->notes(), $this->worth(Books::TILL), $this->worth(Books::EXCHANGE)]);
        $this->balanced();
    }

    public function test_the_cash_up_shows_each_money_by_itself(): void
    {
        $this->rate(25);
        $this->sell(46, [$this->zig(46, 1150)]);
        $this->sell(10, [['method' => 'eft', 'way' => $this->way('ecocash_usd')->id, 'amount' => 10, 'reference' => 'X']]);
        $day = app(CashupService::class)->forDay(now()->toDateString(), $this->branch->id);

        $this->assertSame(56.0, $day['totals']['banked']);
        $this->assertSame([['Cash ZiG', 'ZiG', 1150.0, 46.0], ['EcoCash US$', '$', 10.0, 10.0]], array_map(fn ($w) => [$w['name'], $w['symbol'], $w['taken'], $w['worth']], $day['by_way']));
    }

    public function test_the_screens(): void
    {
        $this->rate(25);
        $this->setSetting('currency.dual_display', true);
        $this->actingAs($this->boss);
        $this->get(route('sales.pos'))->assertOk()->assertInertia(fn ($p) => $p->where('payWays.second.symbol', 'ZiG')->has('payWays.ways', 4));
        $this->post(route('sales.pos.store'), ['customer_id' => $this->walkIn->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 10, 'discount_pct' => 0]],
            'payments' => [$this->zig($total = round(10 * (1 + app(PricingService::class)->rateFor($this->part->id) / 100), 2), round($total * 25, 2))]])->assertSessionHasNoErrors()->assertRedirect(route('sales.pos'));
        $sale = SalesDocument::where('document_type', 'invoice')->latest('id')->first();
        foreach (['sales.invoices.show', 'sales.invoices.print', 'sales.invoices.receipt'] as $page) {
            $this->get(route($page, $sale->id))->assertOk();
        }
        $slip = view('print.sales-receipt', ['invoice' => $sale->load('payments.way', 'customer', 'branch', 'lines', 'salesperson'), 'copies' => 1, 'identity' => app(DocumentIdentityService::class)->for($this->branch->id), 'footerText' => ''])->render();
        $this->assertStringContainsString('Cash ZiG', $slip);
        $this->assertStringContainsString('at 25', $slip);

        $till = $this->way('cash_zwg')->account;
        $this->get(route('finance.takings.index'))->assertOk()->assertInertia(fn ($p) => $p->has('foreign', 3));
        $this->post(route('finance.takings.count'), ['account_id' => $till->id, 'branch_id' => $this->branch->id, 'counted' => $this->notes()])->assertSessionHasNoErrors();
        $this->post(route('finance.takings.move'), ['branch_id' => $this->branch->id, 'from_id' => $till->id, 'to_id' => app(CashPlaces::class)->till()->id, 'amount' => 25, 'got' => 1])->assertSessionHasNoErrors();
        $this->post(route('finance.takings.move'), ['branch_id' => $this->branch->id, 'from_id' => $till->id, 'to_id' => GlAccount::where('account_code', Books::DEBTORS)->value('id'), 'amount' => 25])->assertNotFound();
        $this->get(route('reports.cashup'))->assertOk()->assertInertia(fn ($p) => $p->has('cashup.by_way', 1));

        $this->get(route('admin.currencies.index'))->assertOk()->assertInertia(fn ($p) => $p->has('ways', 8));
        $this->patch(route('admin.currencies.ways.toggle'), ['code' => 'innbucks_usd', 'on' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->way('innbucks_usd')->is_active);
        $this->post(route('admin.currencies.ways.store'), ['name' => 'Second ZiG', 'method' => 'cash', 'currency' => 'ZWG'])->assertSessionHasErrors('way');
        $this->patch(route('admin.currencies.toggle', Currency::where('code', 'ZWG')->first()))->assertSessionHasErrors('way');
    }

    public function test_the_books_balance_after_a_mixed_day(): void
    {
        mt_srand(21);
        $this->rate(26.7713);
        for ($i = 0; $i < 25; $i++) {
            $total = round(mt_rand(100, 9000) / 100, 2);
            $fc = round($total * 26.7713, 2);
            try {
                $sale = $this->sellAny($total, match ($i % 4) {
                    0 => fn ($t) => [['method' => 'cash', 'amount' => $t, 'tendered' => $t + 5]],
                    1 => fn ($t) => [$this->zig($t, round($t * 26.7713, 2), ['tendered' => ceil($t * 26.7713 / 50) * 50, 'change_in_base' => $i % 8 === 1])],
                    2 => fn ($t) => [['method' => 'eft', 'way' => $this->way('ecocash_zwg')->id, 'amount' => $t, 'amount_fc' => round($t * 26.7713, 2), 'reference' => "R{$i}"]],
                    3 => fn ($t) => [['method' => 'cash', 'amount' => round($t / 3, 2), 'tendered' => round($t / 3, 2)], $this->zig($rest = round($t - round($t / 3, 2), 2), round($rest * 26.7713, 2))],
                });
            } catch (DomainException $e) {
                $this->fail($e->userMessage());
            }
            if ($i % 5 === 0) {
                app(SalesPostingService::class)->postCreditNote($sale, [['line_id' => $sale->lines[0]->id, 'qty' => 1, 'restock' => true]], 'refund_cash', 'Back', $this->boss->id);
            }
        }
        $this->rate(27.10);
        app(ForeignMoneyService::class)->revalue('ZWG');
        $this->balanced();
        foreach (['cash_zwg', 'ecocash_zwg'] as $code) {
            $this->assertEqualsWithDelta($this->notes($code) / 27.10, $this->worth($this->way($code)->account), 0.006);
        }
    }

    private function sellAny(float $about, \Closure $payments): SalesDocument
    {
        $price = round($about / 2, 2);
        $rate = app(PricingService::class)->rateFor($this->part->id);
        $gross = round($price * 2 + round($price * 2 * $rate / 100, 2), 2);
        foreach ([0, 0.01, -0.01] as $try) { // VAT is worked out on the total: the last cent may differ
            try {
                return app(SalesPostingService::class)->postInvoice($this->walkIn, $this->branch->id, [['part_id' => $this->part->id, 'qty' => 2, 'unit_price' => $price]], $payments(round($gross + $try, 2)), $this->boss->id)->load('lines');
            } catch (\InvalidArgumentException) {
            }
        }
        $this->fail('No total fits.');
    }
}
