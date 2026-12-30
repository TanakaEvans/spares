<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\Technician;
use App\Models\WorkshopBay;
use App\Services\AssignmentService;
use App\Services\LateJobs;
use App\Services\SettingsService;
use App\Services\WorkshopQueues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Technicians, days and bays. */
class PlanningController extends Controller
{
    use StepsOnAJob;

    public function schedule(Request $request, SettingsService $settings): Response
    {
        try {
            $from = Carbon::parse($request->query('from') ?: 'monday this week')->startOfDay();
        } catch (\Throwable) {
            $from = today()->startOfWeek();
        }
        $to = $from->copy()->addDays(7);
        $jobs = JobCard::seen()->whereIn('status', ['booked', ...LateJobs::BUSY])->with('vehicle:id,registration', 'labours:id,job_card_id,technician_id,hours,outside_by', 'bay:id,name')->get();
        // A job stands on the day it is promised; without a promise on the day the car comes, and work that is late or has no day on today.
        $day = function (JobCard $j): string {
            $on = $j->status === 'booked' ? $j->drop_off_at : ($j->promised_at ?? today());

            return ($j->status !== 'booked' && $on->lt(today()) ? today() : $on)->toDateString();
        };
        $cards = $jobs->filter(fn (JobCard $j) => $day($j) >= $from->toDateString() && $day($j) < $to->toDateString())->flatMap(function (JobCard $j) use ($day) {
            $own = $j->labours->whereNull('outside_by');
            $by = $own->groupBy(fn (JobCardLabour $l) => $l->technician_id ?? $j->technician_id ?? 0)->map(fn ($g) => (float) $g->sum('hours'));
            if ($by->isEmpty()) {
                $by = collect([$j->technician_id ?? 0 => (float) $j->estimated_hours]);
            }

            return $by->map(fn (float $hours, int $who) => ['who' => $who, 'day' => $day($j), 'hours' => round($hours, 1), 'job_id' => $j->id, 'job_number' => $j->job_number, 'plate' => $j->vehicle?->registration, 'status' => $j->status, 'bay' => $j->bay?->name, 'late' => $j->status !== 'booked' && $j->promised_at?->isPast()])->values();
        })->values();

        return Inertia::render('Workshop/Schedule', [
            'days' => collect(range(0, 6))->map(fn (int $i) => $from->copy()->addDays($i)->toDateString()),
            'technicians' => Technician::seen()->active()->orderBy('name')->get(['id', 'name', 'skill_level', 'branch_id'])->map(fn (Technician $t) => $t->only('id', 'name', 'skill_level') + ['room' => (float) $settings->get('workshop.hours_per_day', $t->branch_id)]),
            'cards' => $cards, 'from' => $from->toDateString(), 'before' => $from->copy()->subDays(7)->toDateString(), 'after' => $to->toDateString(),
        ]);
    }

    public function assignments(Request $request, WorkshopQueues $queues): Response
    {
        $jobs = JobCard::seen()->whereIn('status', ['booked', ...LateJobs::BUSY])->with('customer:id,name', 'vehicle:id,registration', 'technician:id,name', 'bay:id,name', 'labours')
            ->when($request->query('show') === 'open', fn ($q) => $q->whereNull('technician_id'))->orderByRaw('promised_at IS NULL')->orderBy('promised_at')->orderBy('id')->limit(200)->get();

        return Inertia::render('Workshop/Assignments', [
            'jobs' => $jobs->map(fn (JobCard $j) => $queues->row($j) + ['branch_id' => $j->branch_id, 'bay_id' => $j->bay_id,
                'tasks' => $j->labours->whereNull('outside_by')->map(fn (JobCardLabour $l) => ['id' => $l->id, 'description' => $l->description, 'hours' => (float) $l->hours, 'technician_id' => $l->technician_id])->values()]),
            'technicians' => Technician::seen()->active()->orderBy('name')->get(['id', 'name', 'branch_id', 'skill_level']),
            'bays' => WorkshopBay::seen()->where('is_active', true)->with('jobs:id,bay_id,job_number,status')->orderBy('name')->get()->map(fn (WorkshopBay $b) => ['id' => $b->id, 'name' => $b->name, 'branch_id' => $b->branch_id, 'job_id' => $b->jobs->first()?->id, 'job_number' => $b->jobs->first()?->job_number]),
            'show' => $request->query('show') === 'open' ? 'open' : null,
        ]);
    }

    public function assign(Request $request, JobCard $job, AssignmentService $assign): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['sometimes', 'nullable', 'integer'], 'bay_id' => ['sometimes', 'nullable', 'integer']]);

        return $this->tryTo($job, function () use ($assign, $job, $data) {
            $assign->job($job, $data);

            return 'Saved.';
        }, 'technician_id');
    }

    public function assignTask(Request $request, JobCardLabour $labour, AssignmentService $assign): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['nullable', 'integer']]);

        return $this->tryTo($labour->jobCard, function () use ($assign, $labour, $data) {
            $assign->task($labour, $data['technician_id'] ?? null);

            return 'Saved.';
        }, 'technician_id');
    }
}
