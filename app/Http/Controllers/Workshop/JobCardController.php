<?php

namespace App\Http\Controllers\Workshop;

use App\Exceptions\DomainException;
use App\Exceptions\UnpricedPartException;
use App\Exceptions\WorkshopException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\InspectionTemplate;
use App\Models\JobCard;
use App\Models\JobCardEstimate;
use App\Models\JobCardEvent;
use App\Models\JobCardPart;
use App\Models\JobFinding;
use App\Models\JobInspection;
use App\Models\Kit;
use App\Models\LabourCode;
use App\Models\Part;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\Technician;
use App\Models\VehicleAdvisedWork;
use App\Models\VehicleMake;
use App\Models\WarrantyClaim;
use App\Models\WorkshopBay;
use App\Models\WorkshopService;
use App\Services\BranchContext;
use App\Services\CarHistoryService;
use App\Services\EstimateService;
use App\Services\JobCardService;
use App\Services\JobCheckService;
use App\Services\JobPartsService;
use App\Services\KitService;
use App\Services\PayWayService;
use App\Services\PricingService;
use App\Services\ReminderService;
use App\Services\WorkshopInvoiceService;
use App\Services\WorkshopQueues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class JobCardController extends Controller
{
    use ListQuery, StepsOnAJob;

    public function __construct(private readonly JobCardService $jobs) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Workshop/Jobs/Index', [
            'jobs' => $this->listApply(
                JobCard::seen()->with('customer:id,name', 'vehicle:id,registration', 'technician:id,name')
                    ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s),
                        fn ($q) => $request->filled('search') ? $q : $q->where('status', '!=', 'booked')), // those are on Bookings
                $request,
                [
                    'searchable' => ['job_number', 'vehicle.registration', 'customer.name'],
                    'sortable' => ['job_number' => 'job_number', 'status' => 'status', 'created_at' => 'created_at'],
                    'dateColumn' => 'created_at',
                    'defaultSort' => ['id' => 'desc'],
                ]
            )->pages(20)
                ->withQueryString()
                ->through(fn (JobCard $j) => [
                    'id' => $j->id,
                    'job_number' => $j->job_number,
                    'customer' => $j->customer?->name,
                    'customer_id' => $j->customer_id,
                    'vehicle' => $j->vehicle?->registration,
                    'vehicle_id' => $j->vehicle_id,
                    'technician' => $j->technician?->name,
                    'technician_id' => $j->technician_id,
                    'status' => $j->status,
                    'created_at' => $j->created_at->toDateString(),
                ]),
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Workshop/Jobs/Create', [
            'branches' => app(BranchContext::class)->choices(),
            'makes' => VehicleMake::orderBy('name')->get(['id', 'name']),
            'vehicle' => $request->filled('vehicle_id')
                ? CustomerVehicle::with('customer', 'make', 'model')->find($request->integer('vehicle_id'))?->forPicker()
                : null,
        ]);
    }

    /** Vehicle search by registration → resolves the owning customer too. */
    public function vehicleLookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['vehicles' => []]);
        }

        $vehicles = CustomerVehicle::with('customer:id,name', 'make:id,name', 'model:id,name')
            ->where(fn ($x) => $x->where('registration', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($y) => $y->where('name', 'like', "%{$q}%")))
            ->orderBy('registration')->limit(8)->get()
            ->map(fn (CustomerVehicle $v) => $v->forPicker());

        return response()->json(['vehicles' => $vehicles]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'vehicle_id' => ['nullable', 'exists:customer_vehicles,id'],
            'reported_fault' => ['nullable', 'string', 'max:2000'],
            'odometer_in' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'odometer_reason' => ['nullable', 'string', 'max:255'],
            'promised_at' => ['nullable', 'date'],
            'authorisation_required' => ['boolean'],
        ]);

        // The car decides who the customer is.
        if (! empty($data['vehicle_id']) && empty($data['customer_id'])) {
            $data['customer_id'] = CustomerVehicle::whereKey($data['vehicle_id'])->value('customer_id');
        }

        try {
            $job = $this->jobs->create($data['branch_id'], $data, $request->user()->id);
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('workshop.jobs.show', $job)
            ->with('success', "Job {$job->job_number} opened.");
    }

    /** Check-in and final check: what to ask, and what was answered. */
    private function checks(JobCard $job): ?array
    {
        $service = app(JobCheckService::class);
        $c = $job->check;
        if (! $c && ! $service->on($job->branch_id)) {
            return null;
        }

        return [
            'on' => $service->on($job->branch_id), 'in_items' => $service->items('checkin', $job->branch_id), 'final_items' => $service->items('final', $job->branch_id),
            'in' => $c?->in_at ? ['at' => $c->in_at->toIso8601String(), 'answers' => $c->in_answers ?? [], 'fuel' => $c->fuel, 'marks' => $c->marks ?? [], 'remarks' => $c->remarks, 'signed_by' => $c->signature_path ? $c->signed_by : null] : null,
            'out_at' => $c?->out_at?->toIso8601String(), 'collected' => $c?->collected_at ? ['at' => $c->collected_at->toIso8601String(), 'by' => $c->collected_by, 'returned' => $c->returned] : null,
        ];
    }

    public function show(Request $request, JobCard $job, WorkshopInvoiceService $invoicing, KitService $kits): Response
    {
        $job->load('customer', 'vehicle.make:id,name', 'vehicle.model:id,name', 'technician:id,name',
            'labours.labourCode:id,code', 'labours.expense', 'billTo', 'labours.technician:id,name', 'estimates.parts', 'estimates.labours', 'deposits.way', 'parts.part:id,part_number', 'parts.transfer.fromBranch:id,name',
            'invoice:id,document_number', 'bay:id,name', 'inspections.technician:id,name', 'findings.inspection:id,name', 'check');

        $claims = WarrantyClaim::where('job_card_id', $job->id)->with('supplier:id,name')->latest('id')->get()
            ->map(fn (WarrantyClaim $c) => [
                'id' => $c->id, 'claim_number' => $c->claim_number, 'status' => $c->status,
                'supplier' => $c->supplier?->name, 'supplier_id' => $c->supplier_id,
                'claim_amount' => (float) $c->claim_amount,
            ]);

        return Inertia::render('Workshop/Jobs/Show', [
            'job' => [
                'id' => $job->id,
                'job_number' => $job->job_number,
                'status' => $job->status,
                'branch_id' => $job->branch_id,
                'customer' => $job->customer?->forPicker(),
                'vehicle' => $job->vehicle ? [
                    'id' => $job->vehicle->id, 'registration' => $job->vehicle->registration,
                    'label' => $job->vehicle->label(),
                    'make' => $job->vehicle->make?->name, 'make_id' => $job->vehicle->make_id,
                    'model' => $job->vehicle->model?->name, 'model_id' => $job->vehicle->model_id, 'variant_id' => $job->vehicle->variant_id, 'year' => $job->vehicle->year,
                ] : null,
                'technician' => $job->technician?->only(['id', 'name']), 'bay_id' => $job->bay_id, 'bay' => $job->bay?->name,
                'owing' => $job->sales_document_id ? (app(WorkshopQueues::class)->owing([$job->sales_document_id])[$job->sales_document_id] ?? 0.0) : null,
                'collected' => $job->check?->collected_at ? ['at' => $job->check->collected_at->toIso8601String(), 'by' => $job->check->collected_by, 'returned' => $job->check->returned] : null,
                'reported_fault' => $job->reported_fault,
                'work_done' => $job->work_done,
                'odometer_in' => $job->odometer_in,
                'odometer_out' => $job->odometer_out,
                'promised_at' => $job->promised_at?->toDateTimeString(),
                'booked_for' => $job->status === 'booked' ? $job->drop_off_at->format('Y-m-d\TH:i') : null,
                'invoice' => $job->invoice?->only(['id', 'document_number']),
                'next_statuses' => $job->nextStatuses(),
                'no_charge_reason' => $job->no_charge_reason,
                'comeback_of' => $job->comebackOf?->only(['id', 'job_number', 'reported_fault']),
                'maybe_comeback' => $job->comeback_answered || in_array($job->status, JobCard::OVER, true) ? null : $this->earlier($job),
                'is_invoiceable' => $job->status === 'completed' && $job->customer_id && ! $job->no_charge_reason,
                'warranty_claims' => $claims,
                'labours' => $job->labours->map(fn ($l) => [
                    'id' => $l->id, 'description' => $l->description, 'code' => $l->labourCode?->code,
                    'labour_code_id' => $l->labour_code_id,
                    'technician' => $l->technician?->name, 'technician_id' => $l->technician_id,
                    'hours' => (float) $l->hours, 'rate' => (float) $l->rate,
                    'line_total' => (float) $l->line_total, 'is_warranty' => $l->is_warranty, 'kit_name' => $l->kit_name,
                    'outside_by' => $l->outside_by, 'supplier_id' => $l->supplier_id, 'expected_cost' => $l->outside_by && $request->user()->mayUse('see.cost') ? (float) $l->cost : null, 'bill' => $l->billCame() ? ['id' => $l->expense_id, 'number' => $l->expense->expense_number] : null,
                ]),
                'payer' => ($job->billTo ?? $job->customer)?->forPicker(), 'pays_else' => $job->bill_to_customer_id !== null, 'order_number' => $job->order_number,
                'needs_order_number' => (bool) ($job->billTo ?? $job->customer)?->needs_order_number,
                'parts' => $job->parts->map(fn ($p) => [
                    'id' => $p->id, 'part_id' => $p->part_id, 'part_number' => $p->part?->part_number,
                    'description' => $p->description, 'qty' => (float) $p->qty, 'unit_price' => (float) $p->unit_price,
                    'status' => $p->status, 'is_warranty' => $p->is_warranty, 'kit_name' => $p->kit_name, 'charged' => $p->charged(),
                    'kept' => (float) $p->qty_kept, 'mine' => $p->asked_by === auth()->id(), 'on_order' => $p->status === 'wanted' ? app(JobPartsService::class)->onItsWay($p->id) : 0.0,
                    'from_branch' => $p->status === 'wanted' && in_array($p->transfer?->status, ['draft', 'dispatched'], true) ? $p->transfer->fromBranch?->name : null,
                ]),
                'costing' => [
                    'labour_billed' => $job->labourBilled(), 'parts_billed' => $job->partsBilled(),
                    'labour_cost' => $job->labourCost(), 'parts_cost' => $job->partsCost(),
                    'total_billed' => $job->totalBilled(), 'total_cost' => $job->totalCost(),
                    'margin_pct' => $job->marginPct(),
                    'small_items' => $invoicing->smallItems($job),
                ],
                'invoice_total' => $job->customer_id ? $invoicing->total($job) : 0.0,
                'agreed' => $job->agreed_by ? ['by' => $job->agreed_by, 'limit' => $job->agreed_limit === null ? null : (float) $job->agreed_limit] : null,
                'deposits' => $job->deposits->map(fn ($d) => ['id' => $d->id, 'amount' => (float) $d->amount, 'state' => $d->state, 'date' => $d->created_at->toDateString(), 'paid' => $d->paidIn()]),
                'deposit_held' => round((float) $job->deposits->where('state', 'held')->sum('amount'), 2),
            ],
            'estimates' => $this->estimates($job),
            'inspections' => $job->inspections->sortByDesc('id')->values()->map(fn (JobInspection $i) => ['id' => $i->id, 'name' => $i->name, 'answers' => $i->answers, 'summary' => $i->summary, 'technician' => $i->technician?->name, 'technician_id' => $i->technician_id, 'started' => $i->created_at->toIso8601String(), 'finished' => $i->finished_at?->toIso8601String()]),
            'findings' => $job->findings->sortBy('id')->values()->map(fn (JobFinding $f) => ['id' => $f->id, 'description' => $f->description, 'urgency' => $f->urgency, 'says' => JobFinding::urgencies()[$f->urgency] ?? $f->urgency, 'state' => $f->state, 'from' => $f->inspection?->name]),
            'history' => $job->events()->with('user:id,name')->latest('id')->limit(300)->get()->map(fn (JobCardEvent $e) => ['id' => $e->id, 'at' => $e->created_at->toIso8601String(), 'what' => $e->what, 'text' => $e->text, 'by' => $e->user?->name]),
            'choices' => [
                'templates' => InspectionTemplate::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'services' => WorkshopService::where('is_active', true)->with('category:id,name')->orderBy('name')->get()->map(fn (WorkshopService $s) => ['id' => $s->id, 'name' => $s->name, 'category' => $s->category?->name]),
                'answers' => JobInspection::ANSWERS, 'urgencies' => JobFinding::urgencies(), 'providers' => Supplier::where('does_outside_work', true)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'bays' => WorkshopBay::where('branch_id', $job->branch_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            ],
            'notes' => $job->photosAndNotes()->with('technician:id,name', 'user:id,name')->latest('id')->get()->map->forPage(),
            'advised' => $job->vehicle_id ? VehicleAdvisedWork::where('vehicle_id', $job->vehicle_id)->where('status', 'open')->latest('id')->get()->map->forPage() : [],
            'checks' => $this->checks($job),
            'storeroom' => app(JobPartsService::class)->storeroom($job->branch_id),
            'vatRate' => app(PricingService::class)->vatRate(),
            'carKits' => $job->vehicle?->make_id ? $kits->cards($kits->forCar($job->branch_id, $job->vehicle->make_id, $job->vehicle->model_id, $job->vehicle->variant_id, $job->vehicle->year), $job->branch_id, $job->customer) : [],
            'labourCodes' => LabourCode::active()->orderBy('code')->get(['id', 'code', 'description', 'standard_hours', 'default_rate']),
            'technicians' => Technician::active()->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $job->branch_id))->orderBy('name')->get(['id', 'name']),
            'makes' => $job->vehicle_id ? [] : VehicleMake::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function transition(Request $request, JobCard $job): RedirectResponse
    {
        $to = $request->validate(['status' => ['required', 'string']])['status'];
        try {
            $this->jobs->transition($job, $to, $request->user()->id);
        } catch (WorkshopException $e) {
            return back()->withErrors(['status' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('success', match ($to) {
            'in_progress' => 'Job started.',
            'completed' => 'Job finished. Now make the invoice.',
            'cancelled' => 'Job cancelled.',
            'closed' => 'Job closed without an invoice.',
            default => 'Job is waiting.',
        });
    }

    public function update(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'vehicle_id' => ['nullable', 'exists:customer_vehicles,id'],
            'technician_id' => ['nullable', 'exists:technicians,id'],
            'work_done' => ['nullable', 'string', 'max:2000'],
            'odometer_in' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'odometer_out' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'odometer_reason' => ['nullable', 'string', 'max:255'],
        ]);
        abort_if(in_array($job->status, JobCard::OVER, true), 422, 'This job is finished.');
        try {
            app(CarHistoryService::class)->assertKilometres($data['vehicle_id'] ?? $job->vehicle_id, $data['odometer_in'] ?? null, $data['odometer_reason'] ?? null, $job->id);
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        if (array_key_exists('technician_id', $data) && $data['technician_id']) {
            $this->jobs->assignTechnician($job, $data['technician_id']);
        }
        $job->update(array_filter($data, fn ($v, $k) => $k !== 'technician_id', ARRAY_FILTER_USE_BOTH));

        return back()->with('success', 'Job updated.');
    }

    /** Is the car back for the same problem as last time? */
    public function comeback(Request $request, JobCard $job): RedirectResponse
    {
        $this->jobs->answerComeback($job, $request->validate(['same' => ['required', 'boolean']])['same']);

        return back()->with('success', $job->comeback_of_id ? 'Marked: the car came back for the same problem.' : 'Noted: this is a new problem.');
    }

    public function noCharge(Request $request, JobCard $job): RedirectResponse
    {
        try {
            $this->jobs->noCharge($job, $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null, $request->user()->id);
        } catch (WorkshopException $e) {
            return back()->withErrors(['status' => $e->userMessage()]);
        }

        return back()->with('success', $job->no_charge_reason ? 'The customer pays nothing for this job.' : 'The customer pays for this job.');
    }

    private function onEstimate(JobCard $job): RedirectResponse
    {
        return in_array($job->status, ['open', 'allocated', 'estimate_sent'], true)
            ? back()->with('success', 'Added to the estimate.')
            : back()->with('warning', 'This waits for the customer. It is on an extra estimate: send it, and write down the answer.');
    }

    /** What the job page shows about estimates; null when this workshop does not use them. */
    private function estimates(JobCard $job): ?array
    {
        $service = app(EstimateService::class);
        if (! $service->on($job->branch_id) && $job->estimates->isEmpty()) {
            return null;
        }
        $fee = $service->inspectionFee($job->branch_id);

        return [
            'on' => $service->on($job->branch_id) && ! $job->no_charge_reason,
            'ask_above' => $service->limit($job),
            'inspection_fee' => $fee ? ['name' => $fee->description] : null,
            'list' => $job->estimates->map(function (JobCardEstimate $e) use ($job, $service) {
                $e->setRelation('jobCard', $job);

                return [
                    'id' => $e->id, 'number' => $e->called(), 'kind' => $e->kind, 'status' => $e->status, 'open' => $e->isOpen(),
                    'total' => $e->isOpen() ? $service->sum($e)['total'] : (float) $e->total_incl, 'approved' => (float) $e->approved_incl,
                    'sent_at' => $e->sent_at?->toIso8601String(), 'decided_at' => $e->decided_at?->toIso8601String(), 'decided_via' => $e->decided_via, 'decided_by' => $e->decided_by_name,
                    'groups' => $service->grouped($e)->map(fn ($g) => $g + ['no' => ! $e->isOpen() && $g['key'] !== 'small' && ! $this->wanted($e, $g)]),
                    'whatsapp' => $e->isOpen() && $job->customer ? app(ReminderService::class)->whatsapp($job->customer->phone, $service->message($e)) : null,
                ];
            }),
        ];
    }

    private function wanted(JobCardEstimate $estimate, array $group): bool
    {
        return $estimate->parts->whereIn('id', $group['parts'])->contains('approved', true) || $estimate->labours->whereIn('id', $group['labours'])->contains('approved', true);
    }

    private function earlier(JobCard $job): ?array
    {
        $before = app(CarHistoryService::class)->possibleComeback($job);

        return $before ? ['id' => $before->id, 'job_number' => $before->job_number, 'days' => (int) $before->completed_at->diffInDays($job->created_at), 'fault' => $before->work_done ?: $before->reported_fault] : null;
    }

    // ── Labour ───────────────────────────────────────────────────────────

    public function addLabour(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'labour_code_id' => ['nullable', 'exists:labour_codes,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'hours' => ['required', 'numeric', 'gte:0'],
            'rate' => ['nullable', 'numeric', 'gte:0'],
            'technician_id' => ['nullable', 'exists:technicians,id'],
            'is_warranty' => ['boolean'], 'ask' => ['boolean'],
        ]);
        $this->jobs->addLabour($job, $data);

        return $job->allLabours()->latest('id')->value('estimate_id') ? $this->onEstimate($job) : back()->with('success', 'Labour added.');
    }

    public function removeLabour(JobCard $job, int $labour): RedirectResponse
    {
        return $this->tryTo($job, function () use ($job, $labour) {
            $this->jobs->removeLabour($job, $labour);

            return 'Labour removed.';
        });
    }

    // ── Parts ────────────────────────────────────────────────────────────

    public function partLookup(Request $request, PricingService $pricing): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $branchId = $request->integer('branch_id') ?: app(BranchContext::class)->currentOrNull()?->id;
        // The job's car is known: what fits it comes first, and shows before anything is typed.
        $car = $request->filled('job_id') ? JobCard::seen()->with('vehicle')->find($request->integer('job_id'))?->vehicle : null;
        $fits = $car?->make_id ? Part::active()->whereHas('fitments', fn ($f) => $f->forVehicle($car->make_id, $car->model_id, $car->variant_id, $car->year)) : null;
        if (mb_strlen($q) < 2) {
            $found = $request->boolean('fitting') && $fits ? $fits->orderBy('description')->limit(60)->get() : collect();
        } else {
            $first = $fits ? (clone $fits)->search($q)->limit(8)->get() : collect();
            $found = $first->concat(Part::search($q)->active()->whereNotIn('id', $first->pluck('id'))->limit(8 - $first->count())->get());
        }
        $fitting = $fits && $found->isNotEmpty() ? (clone $fits)->whereIn('id', $found->pluck('id'))->pluck('id')->all() : [];

        $parts = $found->map(function (Part $p) use ($branchId, $pricing, $fitting) {
            $level = $branchId ? StockLevel::where('part_id', $p->id)->where('branch_id', $branchId)->first() : null;
            try {
                $price = round($pricing->priceFor($p), 2); // default retail list
            } catch (UnpricedPartException) {
                $price = 0.0;
            }

            return [
                'id' => $p->id, 'part_number' => $p->part_number, 'description' => $p->description,
                'on_hand' => (float) ($level->qty_on_hand ?? 0), 'free' => (float) ($level->qty_available ?? 0), 'fits' => in_array($p->id, $fitting, true),
                'avco' => (float) ($level->average_cost ?? 0),
                'price' => $price,
            ];
        });

        return response()->json(['parts' => $parts]);
    }

    public function requestPart(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'gte:0'],
            'is_warranty' => ['boolean'], 'ask' => ['boolean'],
        ]);
        try {
            [$line, $waiting] = app(JobPartsService::class)->ask($job, $data, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['part' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['part' => $e->getMessage()]);
        }

        if ($line->status === 'estimate') {
            return $this->onEstimate($job);
        }

        return $waiting
            ? back()->with('warning', "Part added, but not taken from stock yet. {$waiting}")
            : back()->with('success', $line->status === 'issued' ? 'Part added and taken from stock.' : ((float) $line->qty_kept >= (float) $line->qty ? 'Asked for. The storeroom keeps it aside and hands it over.' : 'Asked for. There is not enough of it on the shelf: the storeroom orders it.'));
    }

    /** A kit on the job: its parts are taken from stock at once, and its labour is added. */
    public function addKit(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['kit_id' => ['required', 'exists:kits,id'], 'level' => ['nullable', 'in:good,better,best'], 'qty' => ['required', 'numeric', 'gt:0', 'max:99'],
            'picks' => ['nullable', 'array'], 'picks.*.part_id' => ['nullable', 'integer'], 'picks.*.off' => ['nullable', 'boolean'], 'ask' => ['boolean']]);
        if (in_array($job->status, ['completed', ...JobCard::OVER], true)) {
            return back()->withErrors(['part' => 'This job is finished. Nothing can be added to it.']);
        }
        try {
            $waiting = $this->jobs->addKit($job, Kit::where('is_active', true)->findOrFail($data['kit_id']), $data['level'] ?? 'good', (float) $data['qty'], $data['picks'] ?? [], $request->user()->id, (bool) ($data['ask'] ?? false));
        } catch (DomainException $e) {
            return back()->withErrors(['part' => $e->userMessage()]);
        }
        if ($job->allParts()->latest('id')->value('status') === 'estimate') {
            return $this->onEstimate($job);
        }

        return $waiting === [] ? back()->with('success', app(JobPartsService::class)->storeroom($job->branch_id) ? 'Kit added. Its parts are asked for from the storeroom.' : 'Kit added. Its parts are taken from stock.')
            : back()->with('warning', 'Kit added, but not everything is in stock yet: '.implode(', ', $waiting).'.');
    }

    public function issuePart(Request $request, JobCard $job, JobCardPart $part): RedirectResponse
    {
        abort_unless($part->job_card_id === $job->id, 404);
        abort_if(app(JobPartsService::class)->storeroom($job->branch_id) && ! $request->user()->mayUse('workshop.parts.hand-over'), 403, 'The storeroom hands this part over.');
        try {
            $this->jobs->issuePart($part, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['part' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['part' => $e->getMessage()]);
        }

        return back()->with('success', 'Part taken from stock.');
    }

    public function returnPart(Request $request, JobCard $job, JobCardPart $part): RedirectResponse
    {
        abort_unless($part->job_card_id === $job->id, 404);
        try {
            $this->jobs->returnPart($part, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['part' => $e->getMessage()]);
        }

        return back()->with('success', 'Part returned to stock.');
    }

    // ── Invoicing ────────────────────────────────────────────────────────

    public function invoice(Request $request, JobCard $job, WorkshopInvoiceService $invoicing): RedirectResponse
    {
        $data = $request->validate([
            'payments' => ['nullable', 'array'],
            ...PayWayService::rules(),
        ]);

        try {
            $invoice = $invoicing->invoiceJob($job, $data['payments'] ?? [], $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['invoice' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('sales.invoices.show', $invoice)
            ->with('success', "Job {$job->job_number} invoiced as {$invoice->document_number}.");
    }
}
