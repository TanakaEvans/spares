<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Part;
use App\Models\PartBrand;
use App\Models\PartCategory;
use App\Models\PriceListItem;
use App\Models\PriceRule;
use App\Models\SalesDocument;
use App\Services\PricingService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Price rules (docs/modules/02-sales-pos/2.13-price-rules.md). */
class PriceRulesTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpKits;

    private function rule(array $with): PriceRule
    {
        return PriceRule::create($with + ['position' => (int) PriceRule::max('position') + 1, 'markup_pct' => 50, 'rounding' => 'none']);
    }

    /** A part we have, with a cost and no typed price. */
    private function unpriced(string $number, float $cost, array $with = []): Part
    {
        $part = $this->stocked($number, 1, $cost, 10);
        PriceListItem::where('part_id', $part->id)->delete();
        $part->update($with);

        return $part;
    }

    /** Both ways of asking must say the same. */
    private function price(Part $part, ?Customer $customer = null, ?Branch $at = null): array
    {
        $pricing = app(PricingService::class);
        $one = $pricing->resolve($part, $customer, ($at ?? $this->north)->id);
        $many = $pricing->many([$part->id], $customer, ($at ?? $this->north)->id)[$part->id];
        $this->assertSame([$one['price'], $one['source'], $one['min_markup']], [$many['price'], $many['source'], $many['min_markup']]);

        return $one;
    }

    public function test_the_first_rule_that_fits_decides_and_a_typed_price_goes_first(): void
    {
        $brakes = PartCategory::create(['name' => 'Brakes T', 'code' => 'BRK-T']);
        $pads = PartCategory::create(['name' => 'Pads T', 'code' => 'PAD-T', 'parent_id' => $brakes->id]);
        $brand = PartBrand::create(['name' => 'Brand T', 'code' => 'BR-T']);
        $pad = $this->unpriced('PAD-1', 100, ['category_id' => $pads->id, 'brand_id' => $brand->id]);
        $box = $this->unpriced('BOX-1', 2000);
        $other = $this->unpriced('OTHER-1', 100);

        $this->assertSame('auto', $this->price($pad)['source']);
        $this->rule(['category_id' => $brakes->id, 'markup_pct' => 45]);
        $this->rule(['brand_id' => $brand->id, 'markup_pct' => 35]);
        $this->rule(['cost_from' => 2000, 'markup_pct' => 20]);

        $this->assertSame([145.0, 'rule'], [$this->price($pad)['price'], $this->price($pad)['source']], 'the part type counts for what is under it');
        $this->assertSame(2400.0, $this->price($box)['price'], 'the first amount is included');
        $this->assertSame([140.0, 'auto'], [$this->price($other)['price'], $this->price($other)['source']]);

        $this->actingAs($this->owner)->post(route('sales.price-rules.move', PriceRule::orderBy('position')->skip(1)->first()), ['to' => 'up'])->assertRedirect();
        $this->assertSame(135.0, $this->price($pad)['price']);

        $this->assertSame([100.0, 'list'], [$this->price($this->filter)['price'], $this->price($this->filter)['source']]);
        $this->turn('sales.price_rules', false);
        $this->assertSame('auto', $this->price($pad)['source']);
    }

    public function test_group_branch_and_days(): void
    {
        $part = $this->unpriced('P-1', 100);
        app(StockLedgerService::class)->post($part->id, $this->south, 'OPENING_BALANCE', 1, 100, 'Test', 1);
        $group = CustomerGroup::create(['name' => 'Garages T']);
        $garage = Customer::create(['customer_number' => 'C-10', 'type' => 'business', 'name' => 'Garage', 'customer_group_id' => $group->id]);
        $this->rule(['customer_group_id' => $group->id, 'markup_pct' => 10]);
        $this->rule(['branch_id' => $this->south->id, 'markup_pct' => 60]);
        $this->rule(['starts_on' => today()->addDay(), 'markup_pct' => 1]);
        $this->rule(['ends_on' => today()->subDay(), 'markup_pct' => 2]);
        $this->rule(['is_active' => false, 'markup_pct' => 3]);
        $this->rule(['starts_on' => today(), 'ends_on' => today(), 'markup_pct' => 25]);

        $this->assertSame(110.0, $this->price($part, $garage)['price']);
        $this->assertSame(125.0, $this->price($part)['price'], 'both days are included');
        $this->assertSame(160.0, $this->price($part, null, $this->south)['price']);
    }

    public function test_rounding_is_on_the_price_the_customer_sees_and_goes_up(): void
    {
        $pricing = app(PricingService::class);
        $rule = $this->rule(['markup_pct' => 40]);
        $end = ['95' => 95, '99' => 99, 'whole' => 0];
        foreach ([0.61, 3.27, 17.5, 86.92, 100, 1234.56] as $i => $cost) {
            $part = $this->unpriced("R-{$i}", $cost);
            foreach ($end as $rounding => $cents) {
                $rule->update(['rounding' => (string) $rounding]);
                $seen = $pricing->computeLine(1, $this->price($part)['price'], 0, 15)['line_total_incl'];
                $plain = $pricing->computeLine(1, round($part->stockLevels()->value('average_cost') * 1.4, 2), 0, 15)['line_total_incl'];
                $this->assertSame($cents, (int) round($seen * 100) % 100, "{$cost} {$rounding} gave {$seen}");
                $this->assertGreaterThanOrEqual($plain - 0.001, $seen);
                $this->assertLessThan($plain + 6, $seen);
            }
        }
    }

    public function test_going_under_the_lowest_needs_a_supervisor(): void
    {
        $part = $this->unpriced('LOW-1', 100);
        $this->setSetting('sales.max_discount_without_approval', 50);
        $this->rule(['markup_pct' => 50, 'min_markup_pct' => 30]);
        $cashier = $this->person('Cashier');
        $sell = fn (float $discount, array $with = []) => $this->actingAs($cashier)->from(route('sales.pos'))->post(route('sales.pos.store'), $with + [
            'customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $part->id, 'qty' => 1, 'discount_pct' => $discount]],
            'payments' => [['method' => 'cash', 'amount' => round(172.5 * (1 - $discount / 100), 2)]],
        ]);

        $sell(10)->assertSessionHasNoErrors(); // 135 before VAT
        $sell(20)->assertSessionHasErrors(); // 120
        $this->assertSame(1, SalesDocument::whereNotNull('gl_journal_id')->count());
        $sell(20, ['supervisor_username' => $this->owner->email, 'supervisor_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertContains('sales.low_price', AuditLog::pluck('action')->all());
        $this->stockIntoBooks();
        $this->assertBooksAgree();
    }

    public function test_the_screen_says_why_and_warns_about_a_rule_that_never_counts(): void
    {
        $part = $this->unpriced('WHY-1', 100);
        $this->actingAs($this->owner);
        $try = fn (Part $p) => $this->getJson(route('sales.price-rules.try', ['part_id' => $p->id]))->assertOk();
        $try($part)->assertJsonPath('price', 161)->assertJsonPath('why', 'No rule fits, so it is cost plus 40%, as for all parts.');

        $this->post(route('sales.price-rules.store'), ['markup_pct' => 50, 'rounding' => 'none', 'is_active' => true])->assertSessionHasNoErrors();
        $this->post(route('sales.price-rules.store'), ['markup_pct' => 20, 'rounding' => 'whole', 'cost_from' => 10, 'cost_to' => 200, 'min_markup_pct' => 5])->assertSessionHasNoErrors();
        $this->get(route('sales.price-rules.index'))->assertInertia(fn ($page) => $page->where('rules.0.says', 'All parts: cost plus 50%')->where('rules.0.covered_by', null)->where('rules.1.covered_by', 1));
        $try($part)->assertJsonPath('why', 'All parts: cost plus 50%.')->assertJsonPath('price', 172.5);
        $this->post(route('sales.price-rules.move', PriceRule::orderByDesc('position')->first()), ['to' => 'up']);
        $try($part)->assertJsonPath('why', 'That cost R10.00 up to R200.00: cost plus 20%.')->assertJsonPath('price', 138)->assertJsonPath('lowest', 120.75);
        $this->assertStringContainsString('Rules do not change that', $try($this->filter)->json('why'));

        $this->post(route('sales.price-rules.store'), ['markup_pct' => 20, 'rounding' => 'none', 'cost_from' => 200, 'cost_to' => 100, 'min_markup_pct' => 30])->assertSessionHasErrors(['cost_to', 'min_markup_pct']);
        $this->assertTrue(AuditLog::where('auditable_type', PriceRule::class)->exists());

        $this->actingAs($this->person('Cashier'))->get(route('sales.price-rules.index'))->assertForbidden();
        $this->actingAs($this->owner);
        $this->turn('sales.price_rules', false);
        $this->get(route('sales.price-rules.index'))->assertForbidden();
    }
}
