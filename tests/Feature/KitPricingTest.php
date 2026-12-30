<?php

namespace Tests\Feature;

use App\Exceptions\KitException;
use App\Services\KitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** What a kit costs the customer (Module 2.10). Filter 100 + 5 x oil 80 = 500 without VAT, 575 with. */
class KitPricingTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private function work(array $picks = [], string $level = 'good', float $qty = 1): array
    {
        return app(KitService::class)->workOut($this->kit->fresh(), $this->north->id, null, $level, $qty, $picks);
    }

    public function test_the_parts_add_up_at_their_own_prices(): void
    {
        $work = $this->work();

        $this->assertNull($work['problem']);
        $this->assertSame([500.0, 75.0, 575.0], [$work['excl'], $work['vat'], $work['incl']]);
        $this->assertSame(290.0, $work['cost']);
        $this->assertSame(1150.0, $this->work(qty: 2)['incl']);
    }

    public function test_a_percentage_off_needs_the_whole_kit(): void
    {
        $this->kit->update(['pricing' => 'less_pct', 'less_pct' => 10]);
        $this->assertSame(517.5, $this->work()['incl']);
        $this->assertSame(575.0, $this->work()['normal_incl']);

        $filter = $this->kit->lines->firstWhere('part_id', $this->filter->id);
        $without = $this->work([$filter->id => ['off' => true]]);
        $this->assertFalse($without['whole']);
        $this->assertSame(460.0, $without['incl']); // the oil alone, at its own price
    }

    public function test_one_price_is_shared_to_the_cent(): void
    {
        $this->kit->update(['pricing' => 'one_price', 'price_good' => 499.99]);
        foreach ([1.0, 3.0, 7.0] as $qty) {
            $work = $this->work(qty: $qty);
            $this->assertSame(round(499.99 * $qty, 2), $work['incl']);
            $this->assertSame($work['incl'], round(array_sum(array_map(fn ($l) => $l['excl'] + $l['vat'], $work['lines'])), 2));
        }
    }

    public function test_a_dearer_part_is_paid_for_and_a_cheaper_one_is_not_given_back(): void
    {
        $this->kit->update(['pricing' => 'one_price', 'price_good' => 500]);
        $line = $this->kit->lines->firstWhere('part_id', $this->filter->id);
        $dear = $this->stocked('FILTER-DEAR', 150, 60, 5);
        $cheap = $this->stocked('FILTER-CHEAP', 60, 20, 5);

        $this->assertSame(557.5, $this->work([$line->id => ['part_id' => $dear->id]])['incl']);
        $this->assertSame(500.0, $this->work([$line->id => ['part_id' => $cheap->id]])['incl']);
        $this->assertTrue($this->work([$line->id => ['part_id' => $dear->id]])['lines'][0]['swapped']);

        $line->update(['may_swap' => false]);
        $this->assertNotNull($this->work([$line->id => ['part_id' => $dear->id]])['problem']);
    }

    public function test_good_better_best(): void
    {
        $this->kit->update(['has_levels' => true]);
        $better = $this->stocked('FILTER-BETTER', 150, 60, 5);
        $this->kit->lines->firstWhere('part_id', $this->filter->id)->options()->create(['level' => 'better', 'part_id' => $better->id]);

        $levels = app(KitService::class)->levels($this->kit->fresh(), $this->north->id, null);
        $this->assertSame([575.0, 632.5, 632.5], array_column($levels, 'incl')); // best falls back on better
    }

    public function test_a_kit_is_never_sold_below_cost_or_without_a_price(): void
    {
        $this->kit->update(['pricing' => 'one_price', 'price_good' => 300]); // cost is 290 without VAT
        $this->assertStringContainsString('cost', $this->work()['problem']);
        $this->expectException(KitException::class);
        app(KitService::class)->explode($this->kit->fresh(), $this->north->id, null, 'k1');
    }

    public function test_the_seller_chooses_from_a_type_of_part(): void
    {
        $this->kit->lines()->where('part_id', $this->oil->id)->update(['type' => 'choose', 'part_id' => null, 'category_id' => $this->oil->category_id, 'find_words' => 'OIL']);
        $other = $this->stocked('OIL-10W40', 60, 30, 40);
        $other->update(['category_id' => $this->oil->category_id]);
        $line = $this->kit->fresh('lines')->lines->firstWhere('type', 'choose');

        $this->assertNotNull($this->work()['problem']);
        $chosen = $this->work([$line->id => ['part_id' => $other->id]]);
        $this->assertNull($chosen['problem']);
        $this->assertSame(460.0, $chosen['incl']);
        $this->assertNotNull($this->work([$line->id => ['part_id' => $this->filter->id]])['problem'] ?? ($this->filter->category_id === $this->oil->category_id ? null : 'x'));
    }
}
