<?php

namespace Tests\Feature;

use App\Models\VehicleMake;
use App\Services\KitService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** How many kits the shelf can make: 6 filters and 23 litres of oil make 4. */
class KitAvailabilityTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    public function test_the_part_that_runs_out_first_decides(): void
    {
        $this->assertSame(['count' => 4, 'part' => 'OIL-5W30'], app(KitService::class)->availability($this->kit, $this->north->id));
        $this->assertSame(0, app(KitService::class)->availability($this->kit, $this->south->id)['count']);
    }

    public function test_parts_kept_for_others_do_not_count_and_a_part_on_two_lines_counts_once(): void
    {
        app(StockLedgerService::class)->reserve($this->filter->id, $this->north, 4);
        $this->assertSame(['count' => 2, 'part' => 'FILTER-1'], app(KitService::class)->availability($this->kit, $this->north->id));

        $this->kit->lines()->create(['sort_order' => 9, 'type' => 'part', 'part_id' => $this->filter->id, 'qty' => 1]);
        $this->assertSame(1, app(KitService::class)->availability($this->kit->fresh(), $this->north->id)['count']);
    }

    public function test_kits_for_a_car_with_the_closest_match_first(): void
    {
        $make = VehicleMake::has('models')->firstOrFail();
        $model = $make->models()->firstOrFail();
        $any = $this->makeKit(['name' => 'Any car of the make'], [[$this->filter, 1]]);
        $any->fitments()->create(['make_id' => $make->id]);
        $this->kit->fitments()->create(['make_id' => $make->id, 'model_id' => $model->id, 'year_from' => 2010, 'year_to' => 2015]);

        $names = fn (?int $year) => app(KitService::class)->forCar($this->north->id, $make->id, $model->id, null, $year)->pluck('name')->all();
        $this->assertSame(['Service', 'Any car of the make'], $names(2012));
        $this->assertSame(['Any car of the make'], $names(2020));
    }
}
