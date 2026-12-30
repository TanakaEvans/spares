<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\Technician;
use App\Models\WorkshopBay;
use Illuminate\Support\Facades\DB;

/** Who works on what, and in which bay. */
class AssignmentService
{
    public function __construct(private readonly JobCardService $jobs) {}

    /** @param array{technician_id?:?int, bay_id?:?int} $data only what is given changes */
    public function job(JobCard $job, array $data): void
    {
        $this->assertOpen($job);
        DB::transaction(function () use ($job, $data) {
            if (array_key_exists('technician_id', $data)) {
                $data['technician_id'] ? $this->jobs->assignTechnician($job, $this->technician($job, $data['technician_id'])->id) : $job->update(['technician_id' => null]);
            }
            if (array_key_exists('bay_id', $data)) {
                $bay = $data['bay_id'] ? WorkshopBay::where('branch_id', $job->branch_id)->where('is_active', true)->lockForUpdate()->find($data['bay_id']) : null;
                if ($data['bay_id'] && ! $bay) {
                    throw new WorkshopException('This bay is at another branch, or not in use.', 'bay_id');
                }
                if ($other = $bay?->jobs()->whereKeyNot($job->id)->first()) {
                    throw new WorkshopException("Job {$other->job_number} stands in {$bay->name}.", 'bay_id');
                }
                $job->update(['bay_id' => $bay?->id]);
            }
        });
    }

    /** One task to one technician; what the hours cost us follows the person. */
    public function task(JobCardLabour $line, ?int $technician): void
    {
        $job = $line->jobCard;
        $this->assertOpen($job);
        if ($line->outside_by) {
            throw new WorkshopException('Another business does this work.', 'technician_id');
        }
        $who = $technician ? $this->technician($job, $technician) : null;
        $line->update(['technician_id' => $who?->id, 'cost' => round((float) $line->hours * (float) ($who ?? $job->technician)?->cost_rate, 2)]);
    }

    private function technician(JobCard $job, int $id): Technician
    {
        return Technician::active()->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $job->branch_id))->find($id)
            ?? throw new WorkshopException('This technician does not work at this branch.', 'technician_id');
    }

    private function assertOpen(JobCard $job): void
    {
        if (in_array($job->status, ['completed', ...JobCard::OVER], true)) {
            throw new WorkshopException('This job is finished.', 'technician_id');
        }
    }
}
