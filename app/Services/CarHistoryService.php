<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\Kit;
use App\Models\SalesDocument;
use App\Models\VehicleServiceHistory;
use App\Models\WarrantyClaim;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The whole life of one car (docs/product/06-workshop-pro.md §6.10): visits, parts, claims, kilometres, and what is due next. */
class CarHistoryService
{
    private const DONE = ['completed', 'invoiced', 'closed'];

    public function __construct(private readonly SettingsService $settings) {}

    /** Newest first; only what this person may open. Each row has a `kind`: visit, bought, claim or note. @return list<array> */
    public function timeline(CustomerVehicle $car): array
    {
        $jobs = JobCard::reachable()->where('vehicle_id', $car->id)->whereNotIn('status', ['booked', 'no_show', 'cancelled'])
            ->with('technician:id,name', 'invoice:id,document_number,total_incl', 'parts.part:id,part_number', 'labours:id,job_card_id,description', 'comebackOf')->get();
        $visits = $jobs->map(fn (JobCard $j) => [
            'kind' => 'visit', 'date' => ($j->invoiced_at ?? $j->completed_at ?? $j->cameOn())->toDateString(), 'km' => $j->odometer_out ?? $j->odometer_in,
            'job_id' => $j->id, 'job_number' => $j->job_number, 'status' => $j->status, 'fault' => $j->reported_fault, 'work' => $j->work_done,
            'labour' => $j->labours->pluck('description')->all(),
            'parts' => $j->parts->where('status', 'issued')->map(fn (JobCardPart $p) => ['id' => $p->part_id, 'number' => $p->part?->part_number, 'description' => $p->description, 'qty' => (float) $p->qty])->values()->all(),
            'technician' => $j->technician?->name, 'technician_id' => $j->technician_id,
            'invoice_id' => $j->sales_document_id, 'invoice_number' => $j->invoice?->document_number, 'total' => $j->invoice ? (float) $j->invoice->total_incl : null,
            'comeback_of' => $j->comebackOf?->only('id', 'job_number'), 'no_charge' => $j->no_charge_reason,
        ]);
        // Older visits that were written down without a job card.
        $notes = VehicleServiceHistory::where('vehicle_id', $car->id)->whereNull('job_card_id')->get()
            ->map(fn ($h) => ['kind' => 'note', 'date' => $h->service_date->toDateString(), 'km' => $h->odometer, 'work' => $h->summary]);
        $bought = SalesDocument::reachable()->where('vehicle_id', $car->id)->where('document_type', 'invoice')->where('status', 'posted')->whereNotIn('id', $jobs->pluck('sales_document_id')->filter())
            ->with('lines.part:id,part_number')->get()
            ->map(fn (SalesDocument $d) => ['kind' => 'bought', 'date' => $d->document_date->toDateString(), 'km' => null, 'invoice_id' => $d->id, 'invoice_number' => $d->document_number, 'total' => (float) $d->total_incl,
                'parts' => $d->lines->map(fn ($l) => ['id' => $l->part_id, 'number' => $l->part?->part_number, 'description' => $l->description, 'qty' => (float) $l->qty])->all()]);
        $claims = WarrantyClaim::whereIn('job_card_id', $jobs->pluck('id'))->with('part:id,part_number,description', 'supplier:id,name')->get()
            ->map(fn (WarrantyClaim $c) => ['kind' => 'claim', 'date' => $c->created_at->toDateString(), 'km' => null, 'claim_id' => $c->id, 'claim_number' => $c->claim_number, 'status' => $c->status, 'fault' => $c->fault,
                'supplier' => $c->supplier?->name, 'supplier_id' => $c->supplier_id, 'parts' => $c->part ? [['id' => $c->part_id, 'number' => $c->part->part_number, 'description' => $c->part->description, 'qty' => 1]] : []]);

        return collect([...$visits, ...$notes, ...$bought, ...$claims])->sortByDesc(fn ($r) => [$r['date'], $r['job_id'] ?? 0])->values()->all();
    }

    /** What the clock showed at each visit, oldest first; `lower` marks one below the visit before. @return list<array{date:string,km:int,lower:bool}> */
    public function kilometres(CustomerVehicle $car): array
    {
        $before = 0;

        return $this->readings($car->id)->map(function (array $r) use (&$before) {
            $row = $r + ['lower' => $r['km'] < $before];
            $before = $r['km'];

            return $row;
        })->all();
    }

    public function lastKilometres(?int $carId, ?int $exceptJob = null): ?int
    {
        return $carId ? $this->readings($carId, $exceptJob)->last()['km'] ?? null : null;
    }

    /** A clock that runs backwards needs a reason: a new instrument, or a typing mistake last time. */
    public function assertKilometres(?int $carId, ?int $km, ?string $reason, ?int $exceptJob = null): void
    {
        $last = $km === null ? null : $this->lastKilometres($carId, $exceptJob);
        if ($last !== null && $km < $last && trim((string) $reason) === '') {
            throw new WorkshopException('At the last visit this car had '.number_format($last, 0, '.', ' ').' km. Check the number, or write why it is lower now.', 'odometer_in');
        }
    }

    /** The finished job this car came back from too soon, if there is one. A person says whether it is the same problem. */
    public function possibleComeback(JobCard $job): ?JobCard
    {
        return ! $job->vehicle_id ? null : JobCard::reachable()->where('vehicle_id', $job->vehicle_id)->where('id', '<', $job->id)->whereIn('status', self::DONE)
            ->where('completed_at', '>=', $job->cameOn()->copy()->subDays((int) $this->settings->get('workshop.comeback_window_days', $job->branch_id)))
            ->latest('completed_at')->first();
    }

    /** A job is over, invoiced or not: write the visit down and say when the car is due again. */
    public function finished(JobCard $job): void
    {
        if (! $job->vehicle_id) {
            return;
        }
        VehicleServiceHistory::firstOrCreate(['vehicle_id' => $job->vehicle_id, 'job_card_id' => $job->id], [
            'service_date' => now()->toDateString(), 'odometer' => $job->odometer_out ?? $job->odometer_in,
            'summary' => mb_substr($job->work_done ?: ($job->reported_fault ?: 'Workshop service'), 0, 255),
        ]);
        $this->nextService($job);
    }

    /** A kit with an interval says when this car is due again. The soonest one counts. */
    private function nextService(JobCard $job): void
    {
        $kit = Kit::withTrashed()->whereIn('id', $job->parts->where('status', 'issued')->pluck('kit_id')->merge($job->labours->pluck('kit_id'))->filter()->unique())
            ->where(fn ($q) => $q->whereNotNull('service_km')->orWhereNotNull('service_months'))->orderByRaw('COALESCE(service_km, 4000000000), service_months')->first();
        if (! $kit) {
            return;
        }
        $km = $job->odometer_out ?? $job->odometer_in;
        $job->vehicle->update([
            'next_service_date' => $kit->service_months ? now()->addMonths($kit->service_months)->toDateString() : null,
            'next_service_km' => $kit->service_km && $km ? $km + $kit->service_km : null, 'next_service_kit_id' => $kit->id,
        ]);
        $this->setDue($job->vehicle);
    }

    /** The day of the next service: its date, or sooner when the car reaches its kilometres first. */
    public function setDue(CustomerVehicle $car): void
    {
        $days = collect([$car->next_service_date, $car->next_service_km ? $this->reaches($car->id, $car->next_service_km) : null])->filter();
        $due = $days->min(fn (Carbon $d) => $d->toDateString());
        if ($due !== $car->service_due_on?->toDateString()) {
            $car->newQuery()->whereKey($car->id)->toBase()->update(['service_due_on' => $due]);
        }
    }

    /** On which day will the clock show this? From how far the car went between its visits; null when that is not known. */
    private function reaches(int $carId, int $km): ?Carbon
    {
        $seen = $this->readings($carId);
        $last = $seen->last();
        if ($last && $last['km'] >= $km) {
            return Carbon::parse($last['date']);
        }
        $first = $seen->first(fn (array $r) => $last && $r['date'] >= Carbon::parse($last['date'])->subYears(2)->toDateString());
        $days = $first ? Carbon::parse($first['date'])->diffInDays(Carbon::parse($last['date'])) : 0;
        $aDay = $days >= 30 ? ($last['km'] - $first['km']) / $days : 0; // two visits in one week say nothing

        return $aDay > 0 ? Carbon::parse($last['date'])->addDays((int) min(3650, ceil(($km - $last['km']) / $aDay))) : null;
    }

    /** @return Collection<int, array{date:string,km:int}> */
    private function readings(int $carId, ?int $exceptJob = null): Collection
    {
        $jobs = JobCard::where('vehicle_id', $carId)->where('status', '!=', 'cancelled')->when($exceptJob, fn ($q) => $q->whereKeyNot($exceptJob))
            ->get(['id', 'created_at', 'arrived_at', 'odometer_in', 'odometer_out'])->sortBy(fn (JobCard $j) => [$j->cameOn()->timestamp, $j->id])
            ->flatMap(fn (JobCard $j) => [[$j->cameOn()->toDateString(), $j->odometer_in], [$j->cameOn()->toDateString(), $j->odometer_out]]);
        $notes = VehicleServiceHistory::where('vehicle_id', $carId)->whereNull('job_card_id')->orderBy('service_date')->get()->map(fn ($h) => [$h->service_date->toDateString(), $h->odometer]);

        return $notes->concat($jobs)->filter(fn ($r) => $r[1] !== null)->map(fn ($r) => ['date' => $r[0], 'km' => (int) $r[1]])
            ->sortBy('date')->values() // stable: readings of one day stay in the order they were taken
            ->reduce(fn (Collection $all, array $r) => $all->last() === $r ? $all : $all->push($r), collect());
    }
}
