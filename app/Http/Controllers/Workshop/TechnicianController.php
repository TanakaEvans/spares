<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\Technician;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\ClockingService;
use App\Services\FeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TechnicianController extends Controller
{
    use ListQuery;

    public function index(Request $request): Response
    {
        $active = JobCard::seen()->whereNotNull('technician_id')
            ->whereIn('status', ['allocated', 'in_progress', 'quality_check'])
            ->selectRaw('technician_id, COUNT(*) as c')->groupBy('technician_id')->pluck('c', 'technician_id');

        return Inertia::render('Workshop/Technicians/Index', [
            'technicians' => $this->listApply(
                Technician::seen()->with('branch:id,name'),
                $request,
                [
                    'searchable' => ['name', 'skill_level', 'branch.name'],
                    'sortable' => ['name' => 'name', 'skill_level' => 'skill_level', 'is_active' => 'is_active'],
                    'defaultSort' => ['name' => 'asc'],
                ]
            )->pages(25)->withQueryString()
                ->through(fn (Technician $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'skill_level' => $t->skill_level,
                    'specialisations' => $t->specialisations,
                    'cost_rate' => (float) $t->cost_rate,
                    'branch' => $t->branch?->name,
                    'is_active' => $t->is_active,
                    'active_jobs' => (int) ($active[$t->id] ?? 0),
                ]),
            'branches' => app(BranchContext::class)->choices(),
            'filters' => $this->listFilters($request),
        ]);
    }

    public function show(Technician $technician): Response
    {
        $technician->load('branch:id,name');

        $jobs = JobCard::seen()->with('customer:id,name', 'vehicle:id,registration', 'invoice:id,document_number')
            ->where('technician_id', $technician->id)
            ->latest('id')->limit(20)->get()
            ->map(fn (JobCard $j) => [
                'id' => $j->id,
                'job_number' => $j->job_number,
                'status' => $j->status,
                'customer' => $j->customer?->name,
                'customer_id' => $j->customer_id,
                'vehicle' => $j->vehicle?->registration,
                'vehicle_id' => $j->vehicle_id,
                'invoice_id' => $j->sales_document_id,
                'invoice_number' => $j->invoice?->document_number,
                'opened_at' => $j->created_at->toDateString(),
                'completed_at' => $j->completed_at?->toDateString(),
            ]);

        $statusCounts = JobCard::seen()->where('technician_id', $technician->id)
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $timeLogs = TechnicianTimeLog::where('technician_id', $technician->id)
            ->selectRaw('COUNT(*) as entries, COALESCE(SUM(minutes), 0) as minutes, MAX(clock_on) as last_clock_on')
            ->first();

        $hoursBooked = (float) JobCardLabour::where('technician_id', $technician->id)->sum('hours');

        return Inertia::render('Workshop/Technicians/Show', [
            'technician' => [
                'id' => $technician->id,
                'name' => $technician->name,
                'employee_id' => $technician->employee_id,
                'skill_level' => $technician->skill_level,
                'specialisations' => $technician->specialisations,
                'cost_rate' => (float) $technician->cost_rate,
                'is_active' => $technician->is_active,
                'branch' => $technician->branch?->name,
                'branch_id' => $technician->branch_id,
                'has_pin' => $technician->pin !== null, 'user_id' => $technician->user_id,
            ],
            'clock' => $this->clock($technician),
            'logins' => User::active()->where('is_support', false)->orderBy('name')->get(['id', 'name']),
            'jobs' => $jobs,
            'productivity' => [
                'jobs_total' => (int) $statusCounts->sum(),
                'jobs_completed' => (int) ($statusCounts['completed'] ?? 0) + (int) ($statusCounts['invoiced'] ?? 0) + (int) ($statusCounts['closed'] ?? 0),
                'jobs_active' => (int) ($statusCounts['allocated'] ?? 0) + (int) ($statusCounts['in_progress'] ?? 0) + (int) ($statusCounts['quality_check'] ?? 0),
                'hours_booked' => round($hoursBooked, 2),
                'hours_logged' => round(((int) ($timeLogs->minutes ?? 0)) / 60, 2),
                'time_log_entries' => (int) ($timeLogs->entries ?? 0),
                'last_clock_on' => $timeLogs?->last_clock_on,
            ],
        ]);
    }

    /** Eight weeks of figures, the newest first; null when this workshop does not use the clock. */
    private function clock(Technician $technician): ?array
    {
        if (! app(FeatureService::class)->enabled('workshop.clocking', $technician->branch_id)) {
            return null;
        }

        return collect(range(0, 7))->map(function (int $back) use ($technician) {
            $from = today()->startOfWeek()->subWeeks($back);

            return ['week' => $from->toDateString()] + app(ClockingService::class)->figures($from->toDateString(), $from->copy()->endOfWeek()->toDateString(), null, $technician->id)[0];
        })->all();
    }

    /** A PIN for the tablet, or a login of their own. Neither is shown again. */
    public function pin(Request $request, Technician $technician): RedirectResponse
    {
        $data = $request->validate([
            'pin' => ['nullable', 'digits:4', 'confirmed'], 'user_id' => ['nullable', 'integer', 'exists:auth_users,id', Rule::unique('technicians', 'user_id')->ignore($technician->id)],
        ], ['pin.digits' => 'A PIN has 4 numbers.', 'pin.confirmed' => 'The two PINs are not the same.', 'user_id.unique' => 'Another mechanic has this login already.']);
        $technician->update(['user_id' => $data['user_id'] ?? null]);
        if (! empty($data['pin'])) {
            app(ClockingService::class)->setPin($technician, $data['pin']);
        }

        return back()->with('success', 'Saved.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'skill_level' => ['required', 'in:apprentice,qualified,master'],
            'specialisations' => ['nullable', 'string', 'max:255'],
            'cost_rate' => ['required', 'numeric', 'min:0'],
            'branch_id' => ['nullable', 'exists:branches,id'],
        ]);
        Technician::create($data + ['is_active' => true]);

        return back()->with('success', "Mechanic {$data['name']} added.");
    }

    public function update(Request $request, Technician $technician): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'skill_level' => ['required', 'in:apprentice,qualified,master'],
            'specialisations' => ['nullable', 'string', 'max:255'],
            'cost_rate' => ['required', 'numeric', 'min:0'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'is_active' => ['boolean'],
        ]);
        $technician->update($data);

        return back()->with('success', "{$technician->name} updated.");
    }
}
