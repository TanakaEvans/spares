<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\Technician;
use App\Services\BranchContext;
use App\Services\LateJobs;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every car in the workshop at a glance (§6.8). With ?wall=1 for a screen on the wall. */
class BoardController extends Controller
{
    /** Column => the statuses in it, in the order the work happens. */
    private const COLUMNS = [
        'booked' => ['booked'],
        'to_start' => ['open', 'allocated', 'approved'],
        'customer' => ['estimate_sent', 'awaiting_customer'],
        'working' => ['in_progress'],
        'parts' => ['awaiting_parts'],
        'waiting' => ['on_hold'],
        'checking' => ['quality_check'],
        'ready' => ['completed'],
    ];

    /** Shown only when there is something in it. */
    private const ONLY_WHEN_USED = ['booked', 'waiting', 'checking'];

    public function index(Request $request, LateJobs $late, SettingsService $settings, BranchContext $branches): Response
    {
        $jobs = JobCard::seen()->with('customer:id,name', 'vehicle.make:id,name', 'vehicle.model:id,name', 'technician:id,name', 'labours:id,job_card_id,hours')
            ->whereIn('status', array_merge(...array_values(self::COLUMNS)))
            ->where(fn ($q) => $q->where('status', '!=', 'booked')->orWhereDate('drop_off_at', today()))
            ->orderByRaw('promised_at IS NULL')->orderBy('promised_at')->orderBy('id')->get();

        $columns = collect(self::COLUMNS)->map(fn (array $statuses) => $jobs->whereIn('status', $statuses)->map(fn (JobCard $j) => [
            'id' => $j->id, 'job_number' => $j->job_number, 'status' => $j->status,
            'customer' => $j->customer?->name, 'customer_id' => $j->customer_id,
            'plate' => $j->vehicle?->registration, 'car' => trim(($j->vehicle?->make?->name ?? '').' '.($j->vehicle?->model?->name ?? '')), 'car_id' => $j->vehicle_id,
            'mechanic' => $j->technician?->name, 'mechanic_id' => $j->technician_id,
            'at' => $j->status === 'booked' ? $j->drop_off_at->toIso8601String() : null,
            'promised_at' => $j->promised_at?->toIso8601String(), 'light' => $late->light($j),
        ])->values())->reject(fn ($cards, string $key) => $cards->isEmpty() && in_array($key, self::ONLY_WHEN_USED, true));

        $branch = $branches->seen();
        $busy = $jobs->whereIn('status', LateJobs::BUSY)->whereNotNull('technician_id')->groupBy('technician_id');

        return Inertia::render('Workshop/Board/Index', [
            'board' => $columns,
            'mechanics' => Technician::active()->when($branch, fn ($q) => $q->where(fn ($x) => $x->whereNull('branch_id')->orWhereIn('branch_id', (array) $branch)))->orderBy('name')->get(['id', 'name'])
                ->map(fn (Technician $t) => ['id' => $t->id, 'name' => $t->name, 'jobs' => $busy->get($t->id)?->count() ?? 0,
                    'hours' => round((float) $busy->get($t->id)?->sum(fn (JobCard $j) => (float) $j->labours->whereNull('outside_by')->sum('hours') ?: (float) $j->estimated_hours), 1)]),
            'hoursADay' => (float) $settings->get('workshop.hours_per_day', is_int($branch) ? $branch : null),
            'wall' => $request->boolean('wall'),
        ]);
    }
}
