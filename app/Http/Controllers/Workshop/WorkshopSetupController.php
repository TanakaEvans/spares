<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\InspectionTemplate;
use App\Models\JobCard;
use App\Models\Kit;
use App\Models\LabourCode;
use App\Models\ServiceCategory;
use App\Models\Supplier;
use App\Models\WorkshopBay;
use App\Models\WorkshopService;
use App\Services\BranchContext;
use App\Services\InspectionService;
use App\Services\JobCardService;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What this workshop offers, looks at and works with. Nothing of it is fixed in the program. */
class WorkshopSetupController extends Controller
{
    use StepsOnAJob;

    // ── Service catalogue ────────────────────────────────────────────────

    public function services(): Response
    {
        return Inertia::render('Workshop/Setup/Services', [
            'services' => WorkshopService::with('category:id,name', 'labourCode:id,code,description', 'kit:id,code,name', 'template:id,name')->orderBy('name')->get()->map(fn (WorkshopService $s) => [
                ...$s->only('id', 'name', 'description', 'service_category_id', 'labour_code_id', 'kit_id', 'inspection_template_id', 'is_active'), 'category' => $s->category?->name,
                'puts' => array_values(array_filter([$s->template ? "Inspection: {$s->template->name}" : null, $s->labourCode ? "Labour: {$s->labourCode->description}" : null, $s->kit ? "Package: {$s->kit->name}" : null])),
            ]),
            'categories' => ServiceCategory::withCount('services')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'sort_order']),
            'labourCodes' => LabourCode::active()->orderBy('description')->get(['id', 'code', 'description']),
            'kits' => Kit::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'templates' => InspectionTemplate::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function saveService(Request $request, ?WorkshopService $service = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('workshop_services', 'name')->ignore($service?->id)], 'description' => ['nullable', 'string', 'max:500'],
            'service_category_id' => ['nullable', 'exists:service_categories,id'], 'labour_code_id' => ['nullable', 'required_without_all:kit_id,inspection_template_id', 'exists:labour_codes,id'],
            'kit_id' => ['nullable', 'exists:kits,id'], 'inspection_template_id' => ['nullable', 'exists:inspection_templates,id'], 'is_active' => ['boolean'],
        ], ['labour_code_id.required_without_all' => 'Choose at least one thing that this service puts on a job.', 'name.unique' => 'There is a service with this name already.']);
        WorkshopService::updateOrCreate(['id' => $service?->id], $data);

        return back()->with('success', 'Service saved.');
    }

    public function saveCategory(Request $request, ?ServiceCategory $category = null): RedirectResponse
    {
        ServiceCategory::updateOrCreate(['id' => $category?->id], $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('service_categories', 'name')->ignore($category?->id)], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:999']]) + ['sort_order' => 0]);

        return back()->with('success', 'Kind of service saved.');
    }

    public function dropCategory(ServiceCategory $category): RedirectResponse
    {
        $category->delete(); // its services stay, without a kind

        return back()->with('success', 'Taken off the list. Its services stay.');
    }

    /** One choice puts everything of the service on the job. */
    public function addToJob(Request $request, JobCard $job, JobCardService $jobs, InspectionService $inspections): RedirectResponse
    {
        $data = $request->validate(['service_id' => ['required', Rule::exists('workshop_services', 'id')->where('is_active', true)]], ['service_id.required' => 'Choose a service.']);
        $service = WorkshopService::with('kit', 'template', 'labourCode')->findOrFail($data['service_id']);
        if (in_array($job->status, ['completed', ...JobCard::OVER], true)) {
            return back()->withErrors(['service' => 'This job is finished. Nothing can be added to it.']);
        }

        return $this->tryTo($job, fn () => DB::transaction(function () use ($job, $jobs, $inspections, $service, $request) {
            if ($service->labourCode) {
                $jobs->addLabour($job, ['labour_code_id' => $service->labour_code_id, 'description' => $service->name]);
            }
            $waiting = $service->kit?->is_active ? $jobs->addKit($job, $service->kit, 'good', 1, [], $request->user()->id) : [];
            if ($service->template && $job->status !== 'booked') {
                $inspections->start($job, $service->template, null);
            }

            return "{$service->name} is on the job.".($waiting ? ' Not everything is in stock: '.implode(', ', $waiting).'.' : '');
        }), 'service');
    }

    // ── Packages: the kits with labour in them ───────────────────────────

    public function packages(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $may = $request->user()->hasRouteAccess('sales.kits.edit');

        return ListPage::show($request, 'workshop', [
            ListPage::col('name', 'Package'), ListPage::col('code', 'Code'), ListPage::col('labour', 'Labour'), ListPage::col('parts', 'Parts', 'number'), ListPage::col('again', 'Due again'), ListPage::col('status', 'Status', 'status'),
        ], Kit::whereHas('lines', fn ($q) => $q->where('type', 'labour'))->with('lines'), [
            'map' => fn (Kit $k) => ['id' => $k->id, 'name' => $k->name, 'code' => $k->code, 'labour' => $k->lines->where('type', 'labour')->pluck('description')->filter()->implode(', ') ?: 'Yes', 'parts' => $k->lines->where('type', '!=', 'labour')->count(),
                'again' => implode(' or ', array_filter([$k->service_km ? number_format($k->service_km, 0, '.', ' ').' km' : null, $k->service_months ? "{$k->service_months} months" : null])) ?: null,
                'status' => $k->is_active ? 'active' : 'inactive', 'actions' => $may ? [['label' => 'Change', 'href' => route('sales.kits.edit', $k)]] : []],
            'searchable' => ['name', 'code'], 'search' => 'Name or code…', 'sort' => ['name' => 'asc'],
            'buttons' => $request->user()->hasRouteAccess('sales.kits.create') ? [['label' => 'New package', 'route' => 'sales.kits.create', 'main' => true]] : [],
            'empty' => 'No package yet. A package is a kit with labour in it: make one with New package.',
        ]);
    }

    // ── Inspection templates ─────────────────────────────────────────────

    public function templates(): Response
    {
        return Inertia::render('Workshop/Setup/Templates', ['templates' => InspectionTemplate::orderBy('name')->get(['id', 'name', 'items', 'is_active'])]);
    }

    public function saveTemplate(Request $request, ?InspectionTemplate $template = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('inspection_templates', 'name')->ignore($template?->id)], 'items' => ['required', 'string', 'max:10000'], 'is_active' => ['boolean']],
            ['items.required' => 'Write at least one thing to look at.', 'name.unique' => 'There is a template with this name already.']);
        $data['items'] = array_slice(array_values(array_unique(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 150), preg_split('/\R/', $data['items']))))), 0, 200);
        InspectionTemplate::updateOrCreate(['id' => $template?->id], $data);

        return back()->with('success', 'Template saved. Inspections that were started keep their old list.');
    }

    // ── Bays ─────────────────────────────────────────────────────────────

    public function bays(BranchContext $branches): Response
    {
        return Inertia::render('Workshop/Setup/Bays', [
            'bays' => WorkshopBay::seen()->with('branch:id,name', 'jobs.vehicle:id,registration')->orderBy('name')->get()->map(fn (WorkshopBay $b) => [...$b->only('id', 'name', 'kind', 'branch_id', 'is_active'), 'branch' => $b->branch?->name,
                'job' => ($j = $b->jobs->first()) ? ['id' => $j->id, 'number' => $j->job_number, 'plate' => $j->vehicle?->registration, 'plate_id' => $j->vehicle_id] : null]),
            'branches' => $branches->choices(),
        ]);
    }

    public function saveBay(Request $request, ?WorkshopBay $bay = null): RedirectResponse
    {
        $mine = app(BranchContext::class)->reachable();
        abort_if($bay?->exists && $mine !== null && ! in_array($bay->branch_id, $mine, true), 403);
        $branch = $bay?->branch_id ?? $request->integer('branch_id');
        $data = $request->validate(['branch_id' => [$bay?->exists ? 'nullable' : 'required', Rule::exists('branches', 'id'), ...($mine === null ? [] : [Rule::in($mine)])],
            'name' => ['required', 'string', 'max:60', Rule::unique('workshop_bays', 'name')->where('branch_id', $branch)->ignore($bay?->id)], 'kind' => ['nullable', 'string', 'max:60'], 'is_active' => ['boolean']], ['name.unique' => 'This branch has a bay with this name already.']);
        WorkshopBay::updateOrCreate(['id' => $bay?->id], ['branch_id' => $branch] + $data);

        return back()->with('success', 'Bay saved.');
    }

    // ── Who does work for us ─────────────────────────────────────────────

    public function providers(): Response
    {
        $worked = DB::table('job_card_labours')->whereNotNull('supplier_id')->groupBy('supplier_id')->selectRaw('supplier_id, COUNT(*) as n')->pluck('n', 'supplier_id');

        return Inertia::render('Workshop/Setup/Providers', [
            'providers' => Supplier::where('does_outside_work', true)->orderBy('name')->get(['id', 'name', 'phone', 'is_active'])->map(fn (Supplier $s) => $s->only('id', 'name', 'phone', 'is_active') + ['jobs' => (int) ($worked[$s->id] ?? 0)]),
            'suppliers' => Supplier::where('does_outside_work', false)->where('is_active', true)->orderBy('name')->limit(2000)->get(['id', 'name']),
        ]);
    }

    public function setProvider(Request $request): RedirectResponse
    {
        $data = $request->validate(['supplier_id' => ['required', 'exists:suppliers,id'], 'on' => ['required', 'boolean']], ['supplier_id.required' => 'Choose a supplier.']);
        Supplier::findOrFail($data['supplier_id'])->update(['does_outside_work' => $data['on']]);

        return back()->with('success', $data['on'] ? 'Added. You can choose them on a job.' : 'Taken off this list. The supplier stays.');
    }
}
