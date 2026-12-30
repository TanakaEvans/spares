<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PartFitment;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\VehicleMake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "What fits this car?" for a make with many parts: one page at a time (8.4). */
class PartsForCarTest extends TestCase
{
    use RefreshDatabase;

    private VehicleMake $make;

    private PartCategory $brakes;

    private PartCategory $filters;

    protected function setUp(): void
    {
        parent::setUp();
        $branch = Branch::factory()->create();
        $user = User::factory()->create(['password_changed_at' => now()]);
        $user->roles()->attach(Role::create(['name' => 'Superuser', 'description' => 'All access'])->id);
        $this->actingAs($user);
        $this->make = VehicleMake::factory()->create(['name' => 'Toyota']);
        $this->filters = PartCategory::factory()->create(['name' => 'Filters']);
        $this->brakes = PartCategory::factory()->create(['name' => 'Brakes']);
        $list = PriceList::create(['name' => 'Retail', 'is_default' => true, 'is_active' => true]);
        foreach (range(1, 60) as $i) {
            $part = Part::factory()->create(['part_number' => sprintf('P-%02d', $i), 'oem_number' => null, 'barcode_ean' => null, 'barcode_code128' => null, 'description' => sprintf('%s no %02d', $i <= 30 ? 'Oil filter' : 'Brake pads', $i), 'category_id' => $i <= 30 ? $this->filters->id : $this->brakes->id]);
            PartFitment::create(['part_id' => $part->id, 'make_id' => $this->make->id]);
            PartFitment::create(['part_id' => $part->id, 'make_id' => $this->make->id, 'year_from' => 2010]); // counted once
            PriceListItem::create(['price_list_id' => $list->id, 'part_id' => $part->id, 'price' => 100 - $i]);
            if (in_array($i, [5, 40, 50], true)) {
                StockLevel::create(['part_id' => $part->id, 'branch_id' => $branch->id, 'qty_on_hand' => $i, 'qty_reserved' => $i === 50 ? 50 : 0, 'average_cost' => 1]);
            }
        }
    }

    private function ask(array $with = []): array
    {
        $props = $this->get(route('vehicle-ref.fitment', ['make_id' => $this->make->id] + $with))->assertOk()->viewData('page')['props'];

        return [collect($props['results']['data'])->pluck('part_number')->all(), $props['results']['total'], $props['summary']];
    }

    private function numbers(int ...$n): array
    {
        return array_map(fn ($i) => sprintf('P-%02d', $i), $n);
    }

    public function test_pages_follow_each_other_across_categories(): void
    {
        [$first, $total, $summary] = $this->ask();
        $this->assertSame($this->numbers(...range(31, 55)), $first);
        $this->assertSame([60, 60, 2], [$total, $summary['all'], $summary['in_stock']]);
        $this->assertSame($this->numbers(...range(56, 60), ...range(1, 20)), $this->ask(['page' => 2])[0]);
        $this->assertSame($this->numbers(...range(21, 30)), $this->ask(['page' => 3])[0]);
        $this->assertSame($this->numbers(...range(21, 30)), $this->ask(['page' => 99])[0], 'past the end: the last page');
    }

    public function test_search_category_and_stock_look_at_all_parts(): void
    {
        [$found, $total, $summary] = $this->ask(['q' => 'filter 30']);
        $this->assertSame([$this->numbers(30), 1, 60, 1], [$found, $total, $summary['all'], $summary['found']]);
        [$found, $total, $summary] = $this->ask(['category' => $this->filters->id, 'page' => 2]);
        $this->assertSame([$this->numbers(...range(26, 30)), 30, 60], [$found, $total, $summary['found']]);
        $this->assertSame($this->numbers(40, 5), $this->ask(['in_stock' => 1])[0]);
        $this->assertSame([[], 0], array_slice($this->ask(['q' => 'gearbox']), 0, 2));
    }

    public function test_every_order_shows_each_part_once(): void
    {
        $this->assertSame($this->numbers(40, 5, 31), array_slice($this->ask(['sort' => 'stock'])[0], 0, 3));
        $this->assertSame($this->numbers(60, 59, 58), array_slice($this->ask(['sort' => 'price'])[0], 0, 3));
        foreach (['category', 'description', 'price', 'stock'] as $sort) {
            $seen = array_merge(...array_map(fn ($page) => $this->ask(['sort' => $sort, 'page' => $page])[0], [1, 2, 3]));
            $this->assertCount(60, array_unique($seen), $sort);
        }
    }

    public function test_the_number_of_questions_does_not_grow_with_the_parts(): void
    {
        $this->ask();
        DB::enableQueryLog();
        $this->ask(['category' => $this->filters->id, 'page' => 2]); // 5 parts
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->ask(['category' => $this->filters->id]); // 25 parts
        $this->assertLessThanOrEqual($few + 3, count(DB::getQueryLog()));
    }
}
