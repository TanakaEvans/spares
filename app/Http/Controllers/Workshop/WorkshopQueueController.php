<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\JobCard;
use App\Models\JobCardEstimate;
use App\Models\JobCardLabour;
use App\Models\JobCardPart;
use App\Models\VehicleServiceHistory;
use App\Services\BranchContext;
use App\Services\EstimateService;
use App\Services\JobCheckService;
use App\Services\WorkshopQueues;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The work lists of the workshop. Each one leads into the job card, where the work itself is done. */
class WorkshopQueueController extends Controller
{
    use StepsOnAJob;

    private const WITH = ['customer:id,name', 'vehicle:id,registration', 'technician:id,name', 'bay:id,name'];

    public function __construct(private readonly WorkshopQueues $queues) {}

    // ── Quotations ───────────────────────────────────────────────────────

    public function estimates(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return $this->quotations($request, $request->string('status')->toString() ?: null);
    }

    public function waiting(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return $this->quotations($request, 'sent');
    }

    private function quotations(Request $request, ?string $status): Response|\Symfony\Component\HttpFoundation\Response
    {
        $all = $request->routeIs('workshop.estimates.index');

        return ListPage::show($request, 'workshop', [
            ListPage::col('number', 'Quotation', sort: 'number'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'),
            ListPage::col('kind', 'For'), ListPage::col('total', 'Total', 'money', sort: 'total_incl'), ListPage::col('sent_at', 'Sent', 'time', sort: 'sent_at'), ListPage::col('status', 'Answer', 'status'),
        ], JobCardEstimate::whereHas('jobCard', fn ($q) => $q->seen())->when($status, fn ($q) => $q->where('status', $status))->with('jobCard.customer:id,name', 'jobCard.vehicle:id,registration', 'parts', 'labours'), [
            'map' => fn (JobCardEstimate $e) => [
                'id' => $e->id, 'number' => $e->called(), 'job_number' => $e->jobCard->job_number, 'job_number_id' => $e->job_card_id, 'plate' => $e->jobCard->vehicle?->registration, 'plate_id' => $e->jobCard->vehicle_id,
                'customer' => $e->jobCard->customer?->name, 'customer_id' => $e->jobCard->customer_id, 'kind' => $e->kind === 'extra' ? 'Extra work' : 'The job',
                'total' => $e->status === 'draft' ? app(EstimateService::class)->sum($e)['total'] : (float) $e->total_incl, 'sent_at' => $e->sent_at?->toIso8601String(), 'status' => $e->status === 'sent' ? 'estimate_sent' : $e->status,
                'actions' => [['label' => $e->status === 'sent' ? 'Write down the answer' : 'Open', 'href' => route('workshop.jobs.show', [$e->job_card_id, 'tab' => 'quotations'])]],
            ],
            'searchable' => ['number', 'jobCard.job_number'], 'search' => 'Quotation or job number…', 'date' => 'created_at', 'sort' => $all ? ['id' => 'desc'] : ['sent_at' => 'asc'],
            'filters' => $all ? ['status' => $status] : [], 'pick' => $all ? ['key' => 'status', 'label' => 'Answer', 'options' => ['draft' => 'Not sent yet', 'sent' => 'Waiting for a yes', 'approved' => 'Approved', 'part_approved' => 'Approved in part', 'declined' => 'Declined']] : null,
            'empty' => $all ? 'No quotations yet. Add labour or parts to a job, and its quotation is made.' : 'No customer has to answer anything.',
        ]);
    }

    // ── Work by others, parts, history ───────────────────────────────────

    public function outside(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $open = $request->string('show')->toString();

        return ListPage::show($request, 'workshop', [
            ListPage::col('description', 'What'), ListPage::col('provider', 'Who does it', link: 'supplier'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'),
            ListPage::col('cost', 'Cost', 'money'), ListPage::col('charged', 'Charged', 'money'), ListPage::col('bill', 'Their bill', link: 'expense'),
        ], JobCardLabour::whereNotNull('outside_by')->where('approved', true)->whereHas('jobCard', fn ($q) => $q->seen()->where('status', '!=', 'cancelled'))->with('jobCard.vehicle:id,registration', 'expense')
            ->when($open === 'open', fn ($q) => $q->where(fn ($x) => $x->whereNull('expense_id')->orWhereHas('expense', fn ($e) => $e->where('status', 'cancelled')))), [
                'map' => fn (JobCardLabour $l) => ['id' => $l->id, 'description' => $l->description, 'provider' => $l->outside_by, 'provider_id' => $l->supplier_id, 'job_number' => $l->jobCard->job_number, 'job_number_id' => $l->job_card_id,
                    'plate' => $l->jobCard->vehicle?->registration, 'plate_id' => $l->jobCard->vehicle_id, 'cost' => (float) $l->cost, 'charged' => (float) $l->line_total,
                    'bill' => $l->billCame() ? $l->expense->expense_number : 'Not here yet', 'bill_id' => $l->billCame() ? $l->expense_id : null,
                    'actions' => [['label' => $l->billCame() ? 'Open' : 'Bill came', 'href' => route('workshop.jobs.show', [$l->job_card_id, 'tab' => 'external'])]]],
                'searchable' => ['description', 'outside_by', 'jobCard.job_number'], 'search' => 'Work, business or job…', 'date' => 'created_at', 'filters' => ['show' => $open ?: null],
                'pick' => ['key' => 'show', 'label' => 'Bills', 'options' => ['open' => 'Bill still to come']], 'empty' => 'No outside work. Add it on a job, under External Services.',
            ]);
    }

    public function issued(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'inventory', [
            ListPage::col('at', 'When', 'time', sort: 'issued_at'), ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('qty', 'How many', 'number'), ListPage::col('job_number', 'Job', link: 'job'),
            ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('cost', 'Cost', 'money'), ListPage::col('status', 'Now', 'status'),
        ], JobCardPart::whereIn('status', ['issued', 'returned'])->whereHas('jobCard', fn ($q) => $q->seen())->with('part:id,part_number', 'jobCard.vehicle:id,registration'), [
            'map' => fn (JobCardPart $p) => ['id' => $p->id, 'at' => $p->issued_at?->toIso8601String(), 'part_number' => $p->part?->part_number, 'part_number_id' => $p->part_id, 'description' => $p->description, 'qty' => (float) $p->qty,
                'job_number' => $p->jobCard->job_number, 'job_number_id' => $p->job_card_id, 'plate' => $p->jobCard->vehicle?->registration, 'plate_id' => $p->jobCard->vehicle_id, 'cost' => round((float) $p->qty * (float) $p->unit_cost, 2), 'status' => $p->status,
                'actions' => $p->status === 'issued' && ! in_array($p->jobCard->status, JobCard::OVER, true) && $request->user()->hasRouteAccess('workshop.jobs.parts.return') ? [['label' => 'Put back', 'url' => route('workshop.jobs.parts.return', [$p->job_card_id, $p->id])]] : []],
            'searchable' => ['description', 'part.part_number', 'jobCard.job_number'], 'search' => 'Part or job…', 'date' => 'issued_at', 'sort' => ['issued_at' => 'desc'], 'empty' => 'No part went to a job yet.',
        ]);
    }

    public function history(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $mine = app(BranchContext::class)->seen();

        return ListPage::show($request, 'workshop', [
            ListPage::col('date', 'Day', 'date', sort: 'service_date'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('car', 'Make and model'), ListPage::col('customer', 'Owner', link: 'customer'), ListPage::col('km', 'Kilometres', 'number'), ListPage::col('summary', 'What was done'), ListPage::col('job_number', 'Job', link: 'job'),
        ], VehicleServiceHistory::with('vehicle.make:id,name', 'vehicle.model:id,name', 'vehicle.customer:id,name', 'jobCard:id,job_number')->whereHas('vehicle')->when($mine, fn ($q) => $q->where(fn ($x) => $x->whereNull('job_card_id')->orWhereHas('jobCard', fn ($j) => $j->whereIn('branch_id', (array) $mine)))), [
            'map' => fn (VehicleServiceHistory $h) => ['id' => $h->id, 'date' => $h->service_date->toDateString(), 'plate' => $h->vehicle->registration, 'plate_id' => $h->vehicle_id, 'car' => trim("{$h->vehicle->make?->name} {$h->vehicle->model?->name}"),
                'customer' => $h->vehicle->customer?->name, 'customer_id' => $h->vehicle->customer_id, 'km' => $h->odometer, 'summary' => $h->summary, 'job_number' => $h->jobCard?->job_number, 'job_number_id' => $h->job_card_id],
            'searchable' => ['summary', 'vehicle.registration', 'jobCard.job_number'], 'search' => 'Plate, work or job…', 'date' => 'service_date', 'sort' => ['service_date' => 'desc', 'id' => 'desc'], 'empty' => 'No visit is finished yet. A visit is written down when its invoice is made.',
        ]);
    }

    public function comebacks(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'workshop', [
            ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('fault', 'What is wrong'),
            ListPage::col('first_number', 'Puts right', link: 'job'), ListPage::col('first_by', 'Done by', link: 'technician'), ListPage::col('days', 'Days after', 'number'), ListPage::col('status', 'Status', 'status'),
        ], JobCard::seen()->whereNotNull('comeback_of_id')->with([...self::WITH, 'comebackOf.technician:id,name']), [
            'map' => fn (JobCard $j) => $this->queues->row($j) + ['first_number' => $j->comebackOf?->job_number, 'first_number_id' => $j->comeback_of_id, 'first_by' => $j->comebackOf?->technician?->name, 'first_by_id' => $j->comebackOf?->technician_id,
                'days' => $j->comebackOf?->completed_at ? (int) $j->comebackOf->completed_at->diffInDays($j->cameOn()) : null],
            'searchable' => ['job_number', 'reported_fault', 'vehicle.registration', 'customer.name'], 'search' => 'Job, plate or customer…', 'date' => 'created_at', 'empty' => 'No car came back for the same problem.',
        ]);
    }

    // ── The end of the line ──────────────────────────────────────────────

    public function quality(Request $request, JobCheckService $checks): Response|\Symfony\Component\HttpFoundation\Response
    {
        $may = $request->user()->hasRouteAccess('workshop.jobs.transition');

        return ListPage::show($request, 'workshop', [
            ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('technician', 'Work by', link: 'technician'), ListPage::col('fault', 'What for'), ListPage::col('promised', 'Promised', 'time'),
        ], $this->queues->quality()->with(self::WITH), [
            'map' => fn (JobCard $j) => $this->queues->row($j) + ['actions' => ! $may ? [] : [
                $checks->needed($j->branch_id) ? ['label' => 'Do the check', 'href' => route('workshop.jobs.show', [$j, 'tab' => 'quality']), 'main' => true] : ['label' => 'Passed', 'url' => route('workshop.jobs.transition', $j), 'data' => ['status' => 'completed'], 'main' => true],
                ['label' => 'More work needed', 'url' => route('workshop.jobs.transition', $j), 'data' => ['status' => 'in_progress']],
            ]],
            'searchable' => ['job_number', 'vehicle.registration', 'customer.name'], 'search' => 'Job, plate or customer…', 'sort' => ['promised_at' => 'asc'], 'empty' => 'No car waits for a check. A technician sends it here from the job card.',
        ]);
    }

    public function ready(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $rows = $this->queues->ready()->with([...self::WITH, 'invoice:id,document_number,total_incl', 'billTo:id,name']);

        return ListPage::show($request, 'workshop', [
            ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('since', 'Ready since', 'time', sort: 'completed_at'),
            ListPage::col('invoice_number', 'Invoice', link: 'invoice'), ListPage::col('owing', 'Still to pay', 'money'), ListPage::col('next', 'Next'),
        ], $rows, [
            'map' => function (JobCard $j) use ($request) {
                $owing = $j->sales_document_id ? ($this->queues->owing([$j->sales_document_id])[$j->sales_document_id] ?? 0.0) : null;
                $invoiced = $j->status !== 'completed';

                return $this->queues->row($j) + ['since' => $j->completed_at->toIso8601String(), 'invoice_number' => $j->invoice?->document_number ?? ($j->no_charge_reason ? 'Free of charge' : 'Not made yet'), 'invoice_number_id' => $j->sales_document_id, 'owing' => $owing,
                    'next' => ! $invoiced ? ($j->no_charge_reason ? 'Close the job' : 'Make the invoice') : ($owing > 0 ? 'On account: may go' : 'Paid: give the car back'),
                    'actions' => [$invoiced && $request->user()->hasRouteAccess('workshop.handover.store')
                        ? ['label' => 'Hand over', 'ask' => 'handover', 'url' => route('workshop.handover.store', $j), 'name' => $j->customer?->name, 'main' => true]
                        : ['label' => 'Open', 'href' => route('workshop.jobs.show', [$j, 'tab' => 'financials'])]]];
            },
            'searchable' => ['job_number', 'vehicle.registration', 'customer.name'], 'search' => 'Job, plate or customer…', 'sort' => ['completed_at' => 'desc'], 'empty' => 'No finished car is waiting here.',
        ]);
    }

    public function handover(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'workshop', [
            ListPage::col('left', 'Left', 'time'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('taken_by', 'Taken by'), ListPage::col('with_it', 'Given back with it'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('invoice_number', 'Invoice', link: 'invoice'),
        ], $this->queues->handedOver()->with([...self::WITH, 'check', 'invoice:id,document_number']), [
            'map' => fn (JobCard $j) => $this->queues->row($j) + ['left' => $j->check->collected_at->toIso8601String(), 'taken_by' => $j->check->collected_by, 'with_it' => $j->check->returned, 'invoice_number' => $j->invoice?->document_number, 'invoice_number_id' => $j->sales_document_id,
                'actions' => [['label' => 'Release note', 'file' => route('workshop.jobs.print', [$j, 'release'])]]],
            'searchable' => ['job_number', 'vehicle.registration', 'customer.name'], 'search' => 'Job, plate or customer…', 'date' => 'completed_at', 'buttons' => [['label' => 'Cars ready for collection', 'route' => 'workshop.ready']], 'empty' => 'No car was handed over yet.',
        ]);
    }

    public function giveBack(Request $request, JobCard $job, JobCheckService $checks): RedirectResponse
    {
        $data = $request->validate(['collected_by' => ['required', 'string', 'max:100'], 'returned' => ['nullable', 'string', 'max:500']], ['collected_by.required' => 'Write down who took the car.']);

        return $this->tryTo($job, function () use ($checks, $job, $data) {
            $checks->collected($job, $data['collected_by'], $data['returned'] ?? null);

            return 'The car is back with its owner.';
        }, 'check');
    }
}
