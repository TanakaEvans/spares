<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\CountryService;
use App\Services\GlPostingService;
use App\Services\PartTax;
use App\Services\PosTerminalService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\SalesQuoteService;
use App\Services\SettingsService;
use App\Services\StockLedgerService;
use App\Services\VatReturnService;
use App\Support\Books;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** VAT type of each part, VAT on the total for each rate, and what a change of the rate does (docs/tasks/23, 20.3, 20.4, 20.12). */
class VatTypesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Customer $walkIn;

    private PriceList $list;

    protected function setUp(): void
    {
        parent::setUp();
        (new ChartOfAccountsSeeder)->run();
        (new FinancialPeriodSeeder)->run();
        (new NumberSequenceSeeder)->run();
        $this->branch = Branch::factory()->create();
        $this->list = PriceList::create(['name' => 'Retail', 'type' => 'retail', 'is_default' => true]);
        $this->walkIn = Customer::create(['customer_number' => 'WALK-IN', 'type' => 'cash', 'name' => 'Cash Customer', 'is_walk_in' => true, 'price_list_id' => $this->list->id, 'credit_limit' => 0]);
    }

    /** The shop's country, with one rate from the start of the year. */
    private function country(string $name, float $rate, array $later = []): void
    {
        config(['countries.packs.'.($name === 'Zimbabwe' ? 'ZW' : 'ZA').'.dated' => ['tax.vat_rate_default' => [['from' => '2020-01-01', 'value' => $rate, 'source' => 'test'], ...$later]]]);
        ($c = Company::first()) ? $c->update(['country' => $name]) : Company::create(['name' => 'Test Spares', 'country' => $name]);
        app(CountryService::class)->forget();
        app(SettingsService::class)->flush();
    }

    private function part(float $price, array $more = []): Part
    {
        $part = Part::factory()->create($more);
        app(StockLedgerService::class)->post($part->id, $this->branch, 'OPENING_BALANCE', 100, 0.50, 'Test', 1);
        PriceListItem::create(['price_list_id' => $this->list->id, 'part_id' => $part->id, 'price' => $price]);

        return $part;
    }

    /** @param array<int, array{0:Part,1:float,2:float}> $goods part, qty, price before VAT */
    private function sell(array $goods, float $pay): SalesDocument
    {
        return app(SalesPostingService::class)->postInvoice($this->walkIn, $this->branch->id,
            array_map(fn ($g) => ['part_id' => $g[0]->id, 'qty' => $g[1], 'unit_price' => $g[2]], $goods),
            [['method' => 'cash', 'amount' => $pay, 'tendered' => $pay]])->load('lines');
    }

    private function adds(SalesDocument $d): void
    {
        $this->assertEqualsWithDelta((float) $d->total_incl, (float) $d->subtotal_excl + (float) $d->vat_amount, 0.001);
        foreach (['subtotal_excl' => 'line_total_excl', 'vat_amount' => 'vat_amount', 'total_incl' => 'line_total_incl'] as $head => $line) {
            $this->assertEqualsWithDelta((float) $d->{$head}, (float) $d->lines->sum($line), 0.001, "{$head} is the sum of the lines");
        }
    }

    public function test_the_type_and_hs_code_come_from_the_part_or_the_nearest_part_type(): void
    {
        $top = PartCategory::create(['name' => 'Books', 'code' => 'BOOK', 'vat_type' => 'zero', 'hs_code' => '4901']);
        $under = PartCategory::create(['name' => 'Manuals', 'code' => 'BOOK-M', 'parent_id' => $top->id]);
        $follows = Part::factory()->create(['category_id' => $under->id]);
        $own = Part::factory()->create(['category_id' => $under->id, 'vat_type' => 'standard', 'hs_code' => '87083010']);
        $plain = Part::factory()->create();

        $this->assertSame([
            $follows->id => ['vat_type' => 'zero', 'hs_code' => '4901'],
            $own->id => ['vat_type' => 'standard', 'hs_code' => '87083010'],
            $plain->id => ['vat_type' => 'standard', 'hs_code' => null],
        ], app(PartTax::class)->many([$follows->id, $own->id, $plain->id]));

        $under->update(['vat_type' => 'exempt']);
        $this->assertSame('exempt', app(PartTax::class)->typeOf($follows->id));
    }

    public function test_mixed_types_on_one_invoice(): void
    {
        $this->country('South Africa', 15);
        $normal = $this->part(100);
        $zero = $this->part(50, ['vat_type' => 'zero']);
        $exempt = $this->part(20, ['vat_type' => 'exempt']);

        $invoice = $this->sell([[$normal, 1, 100], [$zero, 1, 50], [$exempt, 1, 20]], 185);

        $this->assertSame([['standard', 15.0, 15.0], ['zero', 0.0, 0.0], ['exempt', 0.0, 0.0]], $invoice->lines->map(fn ($l) => [$l->vat_type, (float) $l->vat_rate, (float) $l->vat_amount])->all());
        $this->assertSame(['170.00', '15.00', '185.00'], [$invoice->subtotal_excl, $invoice->vat_amount, $invoice->total_incl]);
        $this->assertEqualsWithDelta(15, app(GlPostingService::class)->accountBalance(Books::VAT_OUTPUT), 0.001);
        $this->adds($invoice);

        $row = app(PosTerminalService::class)->lookup($this->branch, $this->walkIn, $zero->part_number, true)->first();
        $this->assertSame('zero', $row['vat_type'], 'the till shows the price the sale will have');

        $credit = app(SalesPostingService::class)->postCreditNote($invoice, [['line_id' => $invoice->lines[1]->id, 'qty' => 1]], 'refund_cash', 'Not needed')->load('lines');
        $this->assertSame(['zero', '0.00', '50.00'], [$credit->lines[0]->vat_type, $credit->vat_amount, $credit->total_incl]);
    }

    public function test_zimbabwe_works_vat_out_on_the_total_and_south_africa_line_by_line(): void
    {
        $parts = [$this->part(1.03), $this->part(1.03), $this->part(1.03), $this->part(1.03)];
        $goods = array_map(fn ($p) => [$p, 1, 1.03], $parts);

        $this->country('South Africa', 15.5);
        $south = $this->sell($goods, 4.76);
        $this->assertSame(['4.12', '0.64', '4.76'], [$south->subtotal_excl, $south->vat_amount, $south->total_incl]);
        $this->assertSame(['0.16'], $south->lines->pluck('vat_amount')->unique()->values()->all());

        $this->country('Zimbabwe', 15.5);
        $north = $this->sell($goods, 4.76);
        $this->assertSame('4.76', $north->total_incl, 'the customer pays the same');
        $this->assertEqualsWithDelta(round(4.76 * 15.5 / 115.5, 2), (float) $north->vat_amount, 0.001);
        $this->adds($south);
        $this->adds($north);

        // Many amounts, so that the cents fall both ways.
        for ($i = 1; $i <= 12; $i++) {
            $lines = array_map(fn ($p) => ['part_id' => $p->id, 'qty' => $i, 'unit_price' => 1.03 + $i * 0.07], $parts);
            $quote = app(SalesQuoteService::class)->createQuote($this->walkIn, $this->branch->id, $lines)->load('lines');
            $this->assertEqualsWithDelta(round((float) $quote->total_incl * 15.5 / 115.5, 2), (float) $quote->vat_amount, 0.001);
            $this->adds($quote);
        }
    }

    public function test_the_rate_changes_at_midnight_and_a_return_keeps_the_old_one(): void
    {
        $this->country('Zimbabwe', 15, [['from' => now()->addDay()->toDateString(), 'value' => 16, 'source' => 'test']]);
        $part = $this->part(100);

        Carbon::setTestNow(now()->setTime(23, 59, 59));
        $this->assertSame(15.0, app(PricingService::class)->vatRate());
        $old = $this->sell([[$part, 2, 100]], 230);

        Carbon::setTestNow(now()->addSecond());
        app(CountryService::class)->forget();
        $this->assertSame(16.0, app(PricingService::class)->vatRate());
        $this->assertSame('116.00', $this->sell([[$part, 1, 100]], 116)->total_incl);

        $credit = app(SalesPostingService::class)->postCreditNote($old, [['line_id' => $old->lines[0]->id, 'qty' => 1]], 'refund_cash', 'Wrong part')->load('lines');
        $this->assertSame(['15.00', '15.00', '115.00'], [$credit->lines[0]->vat_rate, $credit->vat_amount, $credit->total_incl]);
        Carbon::setTestNow();
    }

    public function test_a_shop_without_vat_has_none_whatever_the_type(): void
    {
        config(['features' => ['money.vat' => ['default' => array_fill_keys(['spares', 'both', 'workshop'], false)] + config('features')['money.vat']] + config('features')]);
        $this->assertSame('100.00', $this->sell([[$this->part(100), 1, 100]], 100)->total_incl);
    }

    public function test_the_vat_return_shows_each_type_and_agrees_with_the_books(): void
    {
        $this->country('Zimbabwe', 15.5);
        [$normal, $zero] = [$this->part(100), $this->part(50, ['vat_type' => 'zero'])];
        $invoice = $this->sell([[$normal, 2, 100], [$zero, 1, 50]], 281);
        app(SalesPostingService::class)->postCreditNote($invoice, [['line_id' => $invoice->lines[0]->id, 'qty' => 1]], 'refund_cash', 'Not needed');

        $return = app(VatReturnService::class)->compute(now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertSame([['type' => 'standard', 'rate' => 15.5, 'excl' => 100.0, 'vat' => 15.5], ['type' => 'zero', 'rate' => 0.0, 'excl' => 50.0, 'vat' => 0.0]], $return['sales']);
        $this->assertSame([15.5, 0.0], [$return['output_vat'], $return['other_output']]);
    }

    public function test_the_tax_screen_and_the_parts_without_a_code(): void
    {
        $this->country('Zimbabwe', 15.5, [['from' => now()->addMonth()->toDateString(), 'value' => 16, 'source' => 'test']]);
        $type = PartCategory::create(['name' => 'Pads', 'code' => 'PAD', 'hs_code' => '8708']);
        Part::factory()->create(['category_id' => $type->id]);
        $bare = Part::factory()->create();
        $admin = User::factory()->create(['password_changed_at' => now()]);
        $admin->roles()->attach(Role::firstOrCreate(['name' => 'Superuser'], ['description' => 'All access'])->id);

        $this->actingAs($admin)->get(route('my-business.tax'))->assertInertia(fn ($page) => $page->component('MyBusiness/Tax')
            ->where('office', 'ZIMRA')->where('rate', 15.5)->where('next.value', 16)->where('without_code', 1)->where('fiscal', ['on' => true, 'branches' => 0])->where('numbers.0.label', 'TIN'));
        $this->get(route('inventory.parts.index', ['no_code' => 1]))->assertInertia(fn ($page) => $page->has('parts.data', 1)->where('parts.data.0.id', $bare->id));
    }

    public function test_the_part_type_screen_saves_and_checks_the_code(): void
    {
        $admin = User::factory()->create(['password_changed_at' => now()]);
        $admin->roles()->attach(Role::firstOrCreate(['name' => 'Superuser'], ['description' => 'All access'])->id);
        $type = PartCategory::create(['name' => 'Manuals', 'code' => 'MAN']);
        $send = fn (array $more) => $this->actingAs($admin)->patch(route('inventory.categories.update', $type), $more + ['name' => 'Manuals', 'is_active' => true]);

        $send(['hs_code' => '49'])->assertSessionHasErrors('hs_code');
        $send(['vat_type' => 'half'])->assertSessionHasErrors('vat_type');
        $send(['vat_type' => 'zero', 'hs_code' => '4901'])->assertSessionHasNoErrors();
        $this->assertSame(['zero', '4901'], [$type->fresh()->vat_type, $type->fresh()->hs_code]);
    }
}
