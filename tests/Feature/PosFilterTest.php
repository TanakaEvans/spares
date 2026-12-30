<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Part;
use App\Models\PartFitment;
use App\Models\User;
use App\Models\VehicleMake;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_till_narrows_by_car_engine_and_stock(): void
    {
        $this->seed();
        $make = VehicleMake::first();
        [$fits, $other] = [Part::factory()->create(['part_number' => 'FIT-1']), Part::factory()->create(['part_number' => 'OTHER-1'])];
        PartFitment::create(['part_id' => $fits->id, 'make_id' => $make->id, 'year_from' => 2005, 'year_to' => 2012, 'engine_code' => '2KD-FTV']);
        $user = User::first();
        $user->forceFill(['password_changed_at' => now()])->save();
        $this->actingAs($user);
        $find = fn (array $filters) => $this->getJson(route('sales.pos.part-lookup', $filters))->assertOk()->json('parts.*.part_number');

        $this->assertSame(['FIT-1'], $find(['make_id' => $make->id, 'year' => 2010, 'engine' => '2KD-FTV']));
        $this->assertSame([], $find(['make_id' => $make->id, 'year' => 2020]));
        $this->assertSame([], $find(['make_id' => $make->id, 'in_stock' => '1']));
        app(StockLedgerService::class)->post($fits->id, Branch::first(), 'OPENING_BALANCE', 2, 5, 'DataImport', 1);
        $this->assertSame(['FIT-1'], $find(['make_id' => $make->id, 'in_stock' => '1']));
        $this->get(route('sales.pos'))->assertOk()->assertSee('filterChoices');
    }
}
