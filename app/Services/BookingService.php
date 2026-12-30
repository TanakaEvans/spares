<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\Kit;
use App\Models\Technician;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bookings (docs/product/06-workshop-pro.md §6.3). A booking is a job card with
 * status `booked`: the parts of its kit are ordinary job parts, so keeping them
 * aside, ordering what is missing and what comes in all work as for any job.
 */
class BookingService
{
    public function __construct(
        private readonly JobCardService $jobs,
        private readonly JobPartsService $parts,
        private readonly EstimateService $estimates,
        private readonly SettingsService $settings,
        private readonly FeatureService $features,
    ) {}

    /**
     * @param  array{customer_id:int, vehicle_id:int, reported_fault?:?string, drop_off_at:string, promised_at?:?string, estimated_hours?:?float, technician_id?:?int}  $data
     * @param  array{kit_id:int, level?:?string, qty?:float, picks?:array}|null  $kit
     */
    public function book(int $branchId, array $data, ?array $kit, ?int $userId): JobCard
    {
        $at = Carbon::parse($data['drop_off_at']);
        if ($at->lt(today())) {
            throw new WorkshopException('This day is over already.', 'drop_off_at');
        }

        return DB::transaction(function () use ($branchId, $data, $kit, $userId) {
            $job = $this->jobs->create($branchId, $data, $userId);
            $job->update(['status' => 'booked'] + array_intersect_key($data, array_flip(['drop_off_at', 'estimated_hours', 'technician_id'])));
            if ($kit) {
                $model = Kit::where('is_active', true)->findOrFail($kit['kit_id']);
                // The customer books at the price of the kit: that is a yes to the kit, and to nothing more.
                $this->jobs->addKit($job, $model, $kit['level'] ?? 'good', (float) ($kit['qty'] ?? 1), $kit['picks'] ?? [], $userId);
                if ($this->estimates->on($branchId)) {
                    $job->update(['agreed_by' => mb_substr($job->customer->name, 0, 100), 'agreed_limit' => $this->estimates->agreedSoFar($job)]);
                }
                $this->orderWhatIsMissing($job);
            }

            return $job->fresh();
        });
    }

    private function orderWhatIsMissing(JobCard $job): void
    {
        if (! $this->features->enabled('stock.shelves', $job->branch_id)) {
            return; // this workshop buys nearby: the part shows on Parts for jobs
        }
        $job->parts()->where('status', 'requested')->whereColumn('qty_kept', '<', 'qty')->get()->each(fn (JobCardPart $l) => $this->parts->order($l));
    }

    public function change(JobCard $job, array $data): void
    {
        $this->assertBooked($job);
        $moved = isset($data['drop_off_at']) && ! Carbon::parse($data['drop_off_at'])->isSameDay($job->drop_off_at);
        $job->update($data + ($moved ? ['reminded_at' => null] : []));
    }

    /** The car is here: from now on it is an ordinary job. */
    public function here(JobCard $job): void
    {
        DB::transaction(function () use ($job) {
            $this->assertBooked($job);
            $job->update(['arrived_at' => now(), 'status' => $job->agreed_by !== null ? 'approved' : ($job->technician_id ? 'allocated' : 'open')]);
        });
    }

    public function didNotCome(JobCard $job, ?int $userId): void
    {
        $this->assertBooked($job);
        if ($job->drop_off_at->isFuture()) {
            throw new WorkshopException('The time of this booking is not over yet. Cancel it if the customer called.', 'booking');
        }
        $this->jobs->transition($job, 'no_show', $userId);
    }

    // ── The diary ────────────────────────────────────────────────────────

    /** Everything booked for one day, first car first. */
    public function day(Carbon $day): Collection
    {
        return $this->diary()->onDay('drop_off_at', $day)->orderBy('drop_off_at')->orderBy('id')->get();
    }

    /** Booked for an earlier day and nobody said what happened. */
    public function forgotten(): Collection
    {
        return $this->diary()->where('status', 'booked')->beforeDay('drop_off_at', today())->orderBy('drop_off_at')->limit(50)->get();
    }

    private function diary()
    {
        return JobCard::seen()->whereNotNull('drop_off_at')->where('status', '!=', 'cancelled')
            ->with('customer:id,name,phone', 'vehicle.make:id,name', 'vehicle.model:id,name', 'technician:id,name', 'parts', 'labours:id,job_card_id,kit_name', 'branch:id,name');
    }

    /**
     * Seven days from this one: the hours booked against the hours the mechanics have.
     *
     * @return list<array{day:string, cars:int, hours:float, room:float}>
     */
    public function week(Carbon $from, int|array|null $branchId): array
    {
        $booked = JobCard::seen()->whereNotIn('status', ['cancelled', 'no_show'])->fromDay('drop_off_at', $from)->beforeDay('drop_off_at', $from->copy()->addDays(7))
            ->get(['id', 'drop_off_at', 'estimated_hours'])->groupBy(fn (JobCard $j) => $j->drop_off_at->toDateString());
        $room = $this->hoursADay($branchId);

        return collect(range(0, 6))->map(function (int $i) use ($from, $booked, $room) {
            $day = $from->copy()->addDays($i)->toDateString();
            $jobs = $booked->get($day, collect());

            return ['day' => $day, 'cars' => $jobs->count(), 'hours' => round((float) $jobs->sum('estimated_hours'), 1), 'room' => $room];
        })->all();
    }

    /** What all mechanics together can sell on one day. */
    public function hoursADay(int|array|null $branchId): float
    {
        $rules = is_int($branchId) ? $branchId : null; // several branches: the setting for all
        $mechanics = Technician::active()->when($branchId, fn ($q) => $q->where(fn ($x) => $x->whereNull('branch_id')->orWhereIn('branch_id', (array) $branchId)))->count();

        return round($mechanics * (float) $this->settings->get('workshop.hours_per_day', $rules) * (float) $this->settings->get('workshop.target_utilisation_pct', $rules) / 100, 1);
    }

    public function isFull(JobCard $job): bool
    {
        $day = $this->week($job->drop_off_at->copy()->startOfDay(), $job->branch_id)[0];

        return $day['room'] > 0 && $day['hours'] > $day['room'];
    }

    /** The words of the reminder, ready for WhatsApp. */
    public function reminder(JobCard $job): string
    {
        return strtr((string) $this->settings->get('workshop.booking_message', $job->branch_id), [
            '{customer}' => $job->customer?->name ?? '', '{car}' => $job->vehicle?->label() ?? '',
            '{day}' => $job->drop_off_at->isTomorrow() ? 'tomorrow' : $job->drop_off_at->format('j F'), '{time}' => $job->drop_off_at->format('H:i'),
            '{work}' => $job->reported_fault ?: ($job->labours->first()?->kit_name ?? $job->parts->first()?->kit_name ?? 'the work we agreed'),
            '{business}' => app(DocumentIdentityService::class)->for($job->branch_id)['name'] ?? '',
        ]);
    }

    private function assertBooked(JobCard $job): void
    {
        if ($job->status !== 'booked') {
            throw new WorkshopException('This is not a booking any more.', 'booking');
        }
    }
}
