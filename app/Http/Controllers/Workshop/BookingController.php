<?php

namespace App\Http\Controllers\Workshop;

use App\Exceptions\DomainException;
use App\Exceptions\WorkshopException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\Technician;
use App\Models\VehicleMake;
use App\Services\BookingService;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\PricingService;
use App\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The diary of the workshop (§6.3). */
class BookingController extends Controller
{
    use StepsOnAJob;

    public function __construct(private readonly BookingService $bookings, private readonly BranchContext $branches) {}

    public function index(Request $request): Response
    {
        $day = Carbon::parse($request->validate(['day' => ['nullable', 'date_format:Y-m-d']])['day'] ?? today());
        $tomorrow = $this->bookings->day(today()->addDay())->where('status', 'booked');
        $missed = JobCard::seen()->where('status', 'no_show')->selectRaw('customer_id, count(*) as times')->groupBy('customer_id')->pluck('times', 'customer_id');

        return Inertia::render('Workshop/Bookings/Index', [
            'day' => $day->toDateString(),
            'week' => $this->bookings->week($day->copy()->startOfWeek(), $this->branches->seen()),
            'bookings' => $this->bookings->day($day)->map(fn (JobCard $j) => $this->row($j, (int) ($missed[$j->customer_id] ?? 0)))->values(),
            'forgotten' => $this->bookings->forgotten()->map(fn (JobCard $j) => $this->row($j, (int) ($missed[$j->customer_id] ?? 0)))->values(),
            'tomorrow' => $tomorrow->map(fn (JobCard $j) => $this->row($j, 0) + ['whatsapp' => $j->customer ? app(ReminderService::class)->whatsapp($j->customer->phone, $this->bookings->reminder($j)) : null])->values(),
            'technicians' => $this->technicians(),
            'manyBranches' => ! is_int($this->branches->seen()),
        ]);
    }

    private function row(JobCard $j, int $missed): array
    {
        $waiting = $j->parts->whereIn('status', ['requested', 'wanted'])->filter(fn ($p) => (float) $p->qty_kept < (float) $p->qty);

        return [
            'id' => $j->id, 'job_number' => $j->job_number, 'status' => $j->status, 'at' => $j->drop_off_at->format('Y-m-d\TH:i'), 'promised_at' => $j->promised_at?->format('Y-m-d\TH:i'),
            'car' => $j->vehicle?->label(), 'car_id' => $j->vehicle_id, 'customer' => $j->customer?->name, 'customer_id' => $j->customer_id, 'phone' => $j->customer?->phone, 'missed' => $missed,
            'what' => $j->reported_fault, 'kits' => $j->parts->pluck('kit_name')->merge($j->labours->pluck('kit_name'))->filter()->unique()->values(),
            'hours' => $j->estimated_hours === null ? null : (float) $j->estimated_hours, 'mechanic' => $j->technician?->name, 'mechanic_id' => $j->technician_id,
            'parts' => $j->parts->count(), 'parts_missing' => $waiting->count(), 'reminded' => $j->reminded_at !== null, 'branch' => $j->branch?->name,
        ];
    }

    private function technicians()
    {
        $branch = $this->branches->current()->id;

        return Technician::active()->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch))->orderBy('name')->get(['id', 'name']);
    }

    public function create(Request $request): Response
    {
        $car = $request->filled('vehicle_id') ? CustomerVehicle::with('customer', 'make', 'model')->find($request->integer('vehicle_id')) : null;
        $branch = $this->branches->current();

        return Inertia::render('Workshop/Bookings/Create', [
            'branch' => $branch->only(['id', 'name']),
            'day' => $request->date('day')?->toDateString() ?? today()->toDateString(),
            'what' => mb_substr((string) $request->query('what', ''), 0, 255),
            'vehicle' => $car?->forPicker(),
            'makes' => VehicleMake::orderBy('name')->get(['id', 'name']),
            'technicians' => $this->technicians(),
            'week' => $this->bookings->week(today(), $branch->id),
            'vatRate' => app(PricingService::class)->vatRate(),
            'kits' => app(FeatureService::class)->enabled('sales.kits', $branch->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'exists:customer_vehicles,id'], 'reported_fault' => ['required_without:kit', 'nullable', 'string', 'max:2000'], ...$this->when(true),
            'kit' => ['nullable', 'array'], 'kit.kit_id' => ['required_with:kit', 'exists:kits,id'], 'kit.level' => ['nullable', 'in:good,better,best'], 'kit.qty' => ['nullable', 'numeric', 'gt:0', 'max:99'],
            'kit.picks' => ['nullable', 'array'], 'kit.picks.*.part_id' => ['nullable', 'integer'], 'kit.picks.*.off' => ['nullable', 'boolean'],
        ], ['vehicle_id.required' => 'Choose the car.', 'reported_fault.required_without' => 'Say what the car comes for.']);
        $data['customer_id'] = CustomerVehicle::whereKey($data['vehicle_id'])->value('customer_id');
        try {
            $job = $this->bookings->book($this->branches->current()->id, $data, $data['kit'] ?? null, $request->user()->id);
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors(['kit' => $e->userMessage()]);
        }
        $to = redirect()->route('workshop.bookings.index', ['day' => $job->drop_off_at->toDateString()]);

        return $this->bookings->isFull($job) ? $to->with('warning', 'Booked, but this day now has more work than your mechanics have hours.') : $to->with('success', 'Booked.');
    }

    private function when(bool $new): array
    {
        return [
            'drop_off_at' => [$new ? 'required' : 'sometimes', 'date'], 'promised_at' => ['nullable', 'date', 'after_or_equal:drop_off_at'],
            'estimated_hours' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'technician_id' => ['nullable', Rule::exists('technicians', 'id')->where('is_active', true)],
        ];
    }

    public function update(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate($this->when(false) + ['reported_fault' => ['nullable', 'string', 'max:2000']], ['promised_at.after_or_equal' => 'The car cannot be ready before it is here.']);

        return $this->tryTo($job, function () use ($job, $data) {
            $this->bookings->change($job, $data);

            return 'Booking changed.';
        }, 'booking');
    }

    public function here(JobCard $job): RedirectResponse
    {
        $answer = $this->tryTo($job, function () use ($job) {
            $this->bookings->here($job);

            return 'The car is here. This is its job card.';
        }, 'booking');

        return $job->status === 'booked' ? $answer : redirect()->route('workshop.jobs.show', $job)->with('success', 'The car is here. This is its job card.');
    }

    public function didNotCome(Request $request, JobCard $job): RedirectResponse
    {
        return $this->tryTo($job, function () use ($job, $request) {
            $this->bookings->didNotCome($job, $request->user()->id);

            return 'Written down. The parts that were kept aside are free again.';
        }, 'booking');
    }

    public function reminded(JobCard $job): RedirectResponse
    {
        return $this->tryTo($job, function () use ($job) {
            $job->update(['reminded_at' => now()]);

            return 'Marked as reminded.';
        }, 'booking');
    }
}
