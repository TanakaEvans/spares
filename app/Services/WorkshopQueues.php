<?php

namespace App\Services;

use App\Models\JobCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Which jobs wait at the end of the line: to be checked, to be collected, given back. The one place that says so. */
class WorkshopQueues
{
    public function quality(): Builder
    {
        return JobCard::seen()->where('status', 'quality_check');
    }

    /** The work is finished and nobody wrote down that the car left. */
    public function ready(): Builder
    {
        return JobCard::seen()->whereIn('status', ['completed', 'invoiced', 'closed'])->whereNotNull('completed_at')->whereDoesntHave('check', fn ($q) => $q->whereNotNull('collected_at'));
    }

    public function handedOver(): Builder
    {
        return JobCard::seen()->whereHas('check', fn ($q) => $q->whereNotNull('collected_at'));
    }

    /** One line for Home. @return array{here:int,late:int,waiting:int,quality:int,ready:int} */
    public function short(): array
    {
        $here = fn () => JobCard::seen()->whereIn('status', LateJobs::BUSY);

        return ['here' => $here()->count(), 'late' => $here()->where('promised_at', '<', now())->count(), 'waiting' => JobCard::seen()->whereIn('status', ['estimate_sent', 'awaiting_customer'])->count(),
            'quality' => $this->quality()->count(), 'ready' => $this->ready()->count()];
    }

    /** What is still unpaid on the invoices of these jobs. @param list<int> $documents @return array<int, float> */
    public function owing(array $documents): array
    {
        return $documents === [] ? [] : DB::query()->fromSub(OpenInvoices::query()->whereIntegerInRaw('d.id', $documents)->reorder()->selectRaw('d.id as id, o.charge - o.paid as owing'), 'x')
            ->pluck('owing', 'id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** The columns that nearly every list of jobs has. */
    public function row(JobCard $j): array
    {
        return [
            'id' => $j->id, 'job_number' => $j->job_number, 'job_number_id' => $j->id, 'status' => $j->status, 'fault' => $j->reported_fault,
            'plate' => $j->vehicle?->registration, 'plate_id' => $j->vehicle_id, 'customer' => $j->customer?->name, 'customer_id' => $j->customer_id,
            'technician' => $j->technician?->name, 'technician_id' => $j->technician_id, 'promised' => $j->promised_at?->toIso8601String(),
            'bay' => $j->relationLoaded('bay') ? $j->bay?->name : null, 'comes' => $j->drop_off_at?->toIso8601String(),
        ];
    }
}
