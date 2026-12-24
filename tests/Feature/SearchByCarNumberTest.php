<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\EngineCode;
use App\Models\Part;
use App\Models\PartBrand;
use App\Models\PartFitment;
use App\Models\Role;
use App\Models\SerialNumber;
use App\Models\User;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\CarNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** VIN, number plate, engine number, frame number and serial number find parts (App\Services\CarNumbers). */
class SearchByCarNumberTest extends TestCase
{
    use RefreshDatabase;

    private const VIN = 'AHTFR22G806012345';

    private VehicleMake $toyota;

    private VehicleModel $hilux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->toyota = VehicleMake::create(['name' => 'Toyota', 'code' => 'TOY']);
        $mercedes = VehicleMake::create(['name' => 'Mercedes-Benz', 'code' => 'MB']);
        $this->hilux = VehicleModel::create(['make_id' => $this->toyota->id, 'name' => 'Hilux']);
        $corolla = VehicleModel::create(['make_id' => $this->toyota->id, 'name' => 'Corolla']);
        foreach (['1KD-FTV', '2KD-FTV', '2L', 'HR16DE', 'G4FC'] as $code) {
            EngineCode::create(['code' => $code]);
        }
        $this->part('P1', 'BRAKE PAD FRONT', ['make_id' => $this->toyota->id, 'model_id' => $this->hilux->id, 'year_from' => 2005, 'year_to' => 2015]);
        $this->part('P2', 'BRAKE PAD FRONT', ['make_id' => $this->toyota->id, 'model_id' => $corolla->id]);
        $this->part('P3', 'INJECTOR', ['make_id' => $this->toyota->id, 'model_id' => $this->hilux->id, 'engine_code' => '1KD-FTV', 'year_from' => 2005]);
        $this->part('P4', 'INJECTOR', ['make_id' => $this->toyota->id, 'engine_code' => '2KD-FTV', 'model_id' => $corolla->id]);
        $this->part('P5', 'WHEEL HUB', ['make_id' => $mercedes->id, 'notes' => 'W203, read from the part number: check before selling']);
        $this->part('P6', 'DOOR HANDLE', ['make_id' => $this->toyota->id, 'model_id' => $corolla->id, 'notes' => 'Chassis KDJ120L']);
        $this->part('P7', 'COIL');
        $this->part('P8', 'OIL PUMP - TIIDA HR16DE');
        $this->part('P9', 'OIL 2L');
        $this->part('6205-1KD', 'BALL BEARING'); // its number ends like an engine
        $this->part('Q1', 'BRAKE PAD FORKLIFT', ['make_id' => $this->toyota->id]); // only the make is known
    }

    private function part(string $number, string $description, ?array $fits = null): Part
    {
        $part = Part::factory()->create(['part_number' => $number, 'description' => $description, 'brand_id' => null, 'is_active' => true]);
        if ($fits) {
            PartFitment::create($fits + ['part_id' => $part->id]);
        }

        return $part;
    }

    private function car(array $with = []): CustomerVehicle
    {
        return CustomerVehicle::create($with + ['customer_id' => Customer::create(['customer_number' => 'C'.uniqid(), 'name' => 'Owner', 'is_active' => true])->id, 'registration' => 'DKR 551 L', 'vin' => self::VIN, 'make_id' => $this->toyota->id, 'model_id' => $this->hilux->id, 'year' => 2010, 'is_active' => true]);
    }

    private function find(string $term, bool $ours = true): array
    {
        return Part::search($term, $ours)->orderBy('part_number')->pluck('part_number')->all();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['password_changed_at' => now()]);
        $user->roles()->attach(Role::create(['name' => 'Superuser', 'description' => 'All'])->id);

        return $user;
    }

    public function test_car_engine_chassis_and_brand_find_parts(): void
    {
        $this->assertSame(['P1'], $this->find('hilux brake pad'));
        $this->assertSame(['P3'], $this->find('1KD-FTV'));
        $this->assertSame(['P3'], $this->find('1kdftv injector'));
        $this->assertSame(['P6'], $this->find('KDJ120'));
        $this->assertSame(['P5'], $this->find('w203 hub'));
        Part::where('part_number', 'P7')->first()->update(['brand_id' => PartBrand::create(['name' => 'Bosch', 'code' => 'BOS'])->id]);
        $this->assertSame(['P7'], $this->find('bosch coil'));
        PartFitment::where('engine_code', '1KD-FTV')->first()->delete();
        $this->assertSame([], $this->find('1KD-FTV'));
    }

    public function test_a_car_of_ours_is_found_by_every_number_it_has(): void
    {
        $this->car(['engine_code' => '9XX8877665']);
        foreach ([self::VIN, strtolower(self::VIN), 'AHT FR22G 806 012345', '06012345', 'DKR551L', 'dkr 551 l', 'DKR-551-L', '9XX-8877665'] as $number) {
            $this->assertSame(['P1', 'P3'], $this->find($number), $number);
            $this->assertSame(['P1'], $this->find("{$number} brake pad"), "{$number} brake pad");
            $this->assertSame(['P1'], $this->find("brake pad {$number}"), "brake pad {$number}");
        }
    }

    public function test_a_vin_we_do_not_know_tells_the_maker_and_asks_for_the_model(): void
    {
        $read = app(CarNumbers::class)->read(self::VIN.' brake pad');
        $this->assertStringContainsString('Toyota, built in South Africa', $read['found']['says']);
        $this->assertFalse($read['found']['sure']);
        $this->assertSame(['Corolla', 'Hilux'], $read['found']['models']->pluck('name')->all());
        $this->assertSame('Toyota Hilux brake pad', $read['found']['models']->last()['search']);
        $this->assertSame(['P1', 'P2', 'Q1'], $this->find(self::VIN.' brake pad'));
        $this->assertSame(['P5'], $this->find('WDB2030461A123456'));
        $this->assertStringContainsString('this one has 16', app(CarNumbers::class)->read(substr(self::VIN, 0, 16))['found']['says']);
        $this->assertSame([], $this->find('ZZZFR22G806012345'));
    }

    public function test_a_vin_that_starts_like_one_of_ours_is_the_same_model(): void
    {
        $this->car();
        $read = app(CarNumbers::class)->read('AHTFR22G806099999');
        $this->assertSame($this->hilux->id, $read['fits']['model']);
        $this->assertFalse($read['found']['sure']);
    }

    public function test_an_engine_number_finds_the_parts_of_that_engine(): void
    {
        foreach (['1KD-7654321', '1KD7654321', '1kd 7654321', '1KD-FTV 7654321', '1KDFTV7654321'] as $number) {
            $this->assertSame(['P3'], $this->find($number), $number);
        }
        $this->assertSame([], $this->find('1KD7654321 brake pad'));
        $this->assertSame(['P8'], $this->find('HR16-123456A'));
        $this->assertSame(['G4FC'], app(CarNumbers::class)->read('G4FCAU123456')['found']['engines']);
        $this->assertSame(['P6'], $this->find('KDJ120-0012345'), 'frame number');
        PartFitment::create(['part_id' => Part::where('part_number', 'P7')->value('id'), 'make_id' => $this->toyota->id, 'notes' => 'Chassis ACV51L']);
        $this->assertSame(['P7'], $this->find('ACV51-1234567'), 'starts like the VIN of an Isuzu');
    }

    public function test_the_number_of_a_part_is_always_the_part(): void
    {
        $this->part('1KD7654321', 'SOMETHING ELSE');
        $this->part('DKR551L', 'A PART THAT LOOKS LIKE A PLATE');
        $this->part('90915-YZZD2', 'OIL FILTER 1KD');
        $this->car();
        $this->assertSame(['1KD7654321'], $this->find('1KD7654321'));
        $this->assertSame(['DKR551L'], $this->find('DKR551L'));
        $this->assertSame(['90915-YZZD2'], $this->find('1KD 90915'));
        $this->assertNull(app(CarNumbers::class)->read('hilux 2008 brake')['found']);
    }

    public function test_a_serial_number_finds_its_part(): void
    {
        SerialNumber::create(['part_id' => Part::where('part_number', 'P7')->value('id'), 'serial' => 'SN-55012', 'status' => 'in_stock']);
        $this->assertSame(['P7'], $this->find('sn-55012'));
    }

    public function test_people_from_outside_learn_nothing_about_the_cars_of_others(): void
    {
        $this->car();
        $this->assertSame([], $this->find('DKR551L', false));
        $this->assertStringContainsString('choose it', app(CarNumbers::class)->read(self::VIN, false)['found']['says']);
    }

    public function test_the_till_the_lists_and_search_everywhere(): void
    {
        $car = $this->car();
        Branch::factory()->create(['is_main_branch' => true]);
        $this->actingAs($this->admin());

        $this->getJson(route('sales.pos.part-lookup', ['q' => 'DKR551L brake pad']))->assertOk()
            ->assertJsonPath('parts.0.part_number', 'P1')->assertJsonCount(1, 'parts')
            ->assertJsonPath('read.car.id', $car->id)->assertJsonPath('read.rest', 'brake pad');
        $this->getJson(route('sales.pos.part-lookup', ['q' => self::VIN, 'exact' => 1]))->assertJsonCount(0, 'parts')->assertJsonPath('read.kind', 'VIN');
        $this->getJson(route('sales.pos.part-lookup', ['q' => 'brake pad']))->assertJsonPath('read', null);

        $this->get(route('inventory.parts.index', ['search' => self::VIN]))->assertInertia(fn ($p) => $p->where('numberRead.kind', 'VIN')->has('parts.data', 2));
        $this->get(route('inventory.stock.index', ['search' => self::VIN]))->assertOk();
        $this->get(route('workshop.vehicles.index', ['search' => 'dkr551l']))->assertInertia(fn ($p) => $p->has('vehicles.data', 1));

        $this->getJson(route('vehicle-ref.fitment.vehicles', ['q' => 'DKR551L']))->assertJsonPath('vehicles.0.model_id', $this->hilux->id)->assertJsonPath('vehicles.0.year', 2010);
        $this->getJson(route('vehicle-ref.fitment.vehicles', ['q' => '1KD7654321']))->assertJsonPath('vehicles.0.model_id', $this->hilux->id);
        $this->getJson(route('vehicle-ref.fitment.vehicles', ['q' => 'AHTZZ22G806012345']))->assertJsonCount(2, 'vehicles');

        $cars = collect($this->getJson('/search?q=dkr551')->json('groups'))->firstWhere('group', 'Cars');
        $this->assertStringContainsString('DKR 551 L', $cars['items'][0]['label']);
    }

    public function test_a_scanned_licence_disc(): void
    {
        $disc = '%MVL1CC54%0154%4024T0E6%1%4024052ABCDE%ABC123L%XYZ987L%Pick-up / Bakkie%TOYOTA%HILUX 2.8 GD-6%White / Wit%AHTFR22G806012399%1GD1234567%2027-05-31%';
        $read = app(CarNumbers::class)->read($disc);
        $this->assertSame('Licence disc', $read['found']['kind']);
        $this->assertSame($this->hilux->id, $read['fits']['model']);
    }
}
