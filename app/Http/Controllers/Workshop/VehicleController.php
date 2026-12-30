<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\VehicleAdvisedWork;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\CarHistoryService;
use App\Services\CarNumbers;
use App\Support\LicenceDisc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    use ListQuery;

    public function index(Request $request): Response
    {
        return Inertia::render('Workshop/Vehicles/Index', [
            'vehicles' => $this->listApply(
                CustomerVehicle::with('customer:id,name', 'make:id,name', 'model:id,name'),
                $request,
                [
                    'searchable' => ['registration', 'vin', 'engine_code', 'customer.name', 'make.name', 'model.name'],
                    'plates' => ['registration', 'vin', 'engine_code'],
                    'sortable' => ['registration' => 'registration', 'year' => 'year', 'next_service_date' => 'next_service_date', 'created_at' => 'created_at'],
                    'defaultSort' => ['registration' => 'asc'],
                ]
            )->pages(20)
                ->withQueryString()
                ->through(fn (CustomerVehicle $v) => [
                    'id' => $v->id,
                    'registration' => $v->registration,
                    'make_model' => trim(($v->make?->name ?? '').' '.($v->model?->name ?? '')) ?: '—',
                    'model_id' => $v->model_id,
                    'year' => $v->year,
                    'next_service_date' => $v->next_service_date?->toDateString(),
                    'next_service_km' => $v->next_service_km,
                    'customer' => $v->customer?->name,
                    'customer_id' => $v->customer_id,
                ]),
            'filters' => $this->listFilters($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Workshop/Vehicles/Create', [
            'makes' => VehicleMake::orderBy('name')->get(['id', 'name']),
            'customer' => $request->filled('customer_id')
                ? Customer::where('is_walk_in', false)->find($request->integer('customer_id'))?->only(['id', 'name', 'customer_number'])
                : null,
        ]);
    }

    public function customerLookup(Request $request): JsonResponse
    {
        return response()->json(['customers' => Customer::pick((string) $request->query('q', ''))]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate($this->rules(), $this->words());
        $this->assertOneCar($data['registration']);

        $vehicle = CustomerVehicle::create($data + ['is_active' => true]);

        if ($request->wantsJson()) {
            return response()->json(['vehicle' => $vehicle->fresh(['customer', 'make', 'model'])->forPicker()], 201);
        }

        return redirect()->route('workshop.vehicles.show', $vehicle)
            ->with('success', "Car {$vehicle->registration} saved.");
    }

    public function show(CustomerVehicle $vehicle, CarHistoryService $history): Response
    {
        $vehicle->load('customer', 'make:id,name', 'model:id,name', 'variant:id,name');

        return Inertia::render('Workshop/Vehicles/Show', [
            'vehicle' => [
                'id' => $vehicle->id, 'registration' => $vehicle->registration, 'vin' => $vehicle->vin,
                'make' => $vehicle->make?->name, 'make_id' => $vehicle->make_id, 'model' => $vehicle->model?->name, 'model_id' => $vehicle->model_id,
                'variant' => $vehicle->variant?->name, 'year' => $vehicle->year, 'engine_code' => $vehicle->engine_code, 'colour' => $vehicle->colour, 'notes' => $vehicle->notes,
                'customer' => $vehicle->customer?->only(['id', 'name', 'customer_number', 'phone']),
                'next_service_date' => $vehicle->next_service_date?->toDateString(), 'next_service_km' => $vehicle->next_service_km, 'licence_expiry' => $vehicle->licence_expiry?->toDateString(),
            ],
            'advised' => VehicleAdvisedWork::where('vehicle_id', $vehicle->id)->where('status', 'open')->latest('id')->get()->map->forPage(),
            'timeline' => $history->timeline($vehicle),
            'kilometres' => $history->kilometres($vehicle),
            'makes' => VehicleMake::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, CustomerVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['next_service_date' => ['nullable', 'date'], 'next_service_km' => ['nullable', 'integer', 'min:0', 'max:9999999'], 'notes' => ['nullable', 'string', 'max:2000']], $this->words());
        $this->assertOneCar($data['registration'], $vehicle->id);
        $vehicle->update($data);
        app(CarHistoryService::class)->setDue($vehicle);

        return back()->with('success', "Car {$vehicle->registration} saved.");
    }

    /** The models of one make, for the car forms. */
    public function models(Request $request): JsonResponse
    {
        return response()->json(['models' => VehicleModel::where('make_id', $request->integer('make_id'))->orderBy('name')->get(['id', 'name'])]);
    }

    private function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'registration' => ['required', 'string', 'max:20'],
            'vin' => ['nullable', 'string', 'size:17'],
            'make_id' => ['nullable', 'exists:vehicle_makes,id'],
            'model_id' => ['nullable', 'exists:vehicle_models,id'],
            'variant_id' => ['nullable', 'exists:vehicle_variants,id'],
            'year' => ['nullable', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'engine_code' => ['nullable', 'string', 'max:30'],
            'colour' => ['nullable', 'string', 'max:40'],
            'licence_expiry' => ['nullable', 'date'],
        ];
    }

    private function words(): array
    {
        return ['vin.size' => 'A VIN is exactly 17 characters.'];
    }

    /** One active vehicle per registration. */
    /** A licence disc was scanned: the car we know, or its details for the form. */
    public function disc(Request $request): JsonResponse
    {
        $disc = LicenceDisc::read($request->validate(['code' => ['required', 'string', 'max:600']])['code']);
        if (! $disc) {
            return response()->json(['message' => 'This is not a licence disc we can read. Type the number plate.'], 422);
        }
        $car = CustomerVehicle::with('customer', 'make', 'model')->where('is_active', true)->where('vin', $disc['vin'])->first()
            ?? CustomerVehicle::with('customer', 'make', 'model')->where('is_active', true)->whereRaw("REPLACE(REPLACE(UPPER(registration), ' ', ''), '-', '') = ?", [LicenceDisc::plain($disc['registration'])])->first();
        if ($car) {
            // The disc is the newest paper of this car.
            $car->fill(array_filter(['vin' => $car->vin ? null : $disc['vin'], 'colour' => $car->colour ? null : mb_substr($disc['colour'], 0, 40),
                'licence_expiry' => $disc['licence_expiry'] > ($car->licence_expiry?->toDateString() ?? '') ? $disc['licence_expiry'] : null]))->save();

            return response()->json(['vehicle' => $car->forPicker()]);
        }
        [$make, $model] = CarNumbers::named($disc['make'], $disc['model']);

        return response()->json(['car' => ['registration' => $disc['registration'], 'vin' => $disc['vin'], 'colour' => mb_substr($disc['colour'], 0, 40), 'engine_code' => mb_substr($disc['engine_code'], 0, 30), 'licence_expiry' => $disc['licence_expiry'] ?? '',
            'make_id' => $make?->id ?? '', 'model_id' => $model?->id ?? '', 'on_disc' => trim("{$disc['make']} {$disc['model']}")]]);
    }

    private function assertOneCar(string $plate, ?int $except = null): void
    {
        if (CustomerVehicle::where('registration', $plate)->where('is_active', true)->when($except, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['registration' => "A car with number plate {$plate} is already on the system."]);
        }
    }
}
