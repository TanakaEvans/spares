<?php

namespace App\Http\Controllers\Workshop;

use App\Exceptions\WorkshopException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\InspectionTemplate;
use App\Models\JobCard;
use App\Models\JobFinding;
use App\Models\JobInspection;
use App\Services\InspectionService;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Looking at the car, and what comes of it (docs/product/17-inner-menus.md §17.4). */
class InspectionController extends Controller
{
    use StepsOnAJob;

    public function __construct(private readonly InspectionService $inspections) {}

    /** Inspections that are not finished, and findings nobody did anything with. */
    public function index(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $show = in_array($request->query('show'), ['findings', 'all'], true) ? $request->query('show') : null;
        $common = ['filters' => ['show' => $show], 'pick' => ['key' => 'show', 'label' => 'To finish', 'options' => ['findings' => 'Findings to put on a quotation', 'all' => 'All inspections']]];
        $car = fn (JobCard $j) => ['job_number' => $j->job_number, 'job_number_id' => $j->id, 'plate' => $j->vehicle?->registration, 'plate_id' => $j->vehicle_id, 'customer' => $j->customer?->name, 'customer_id' => $j->customer_id];
        $where = [ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer')];

        if ($show === 'findings') {
            return ListPage::show($request, 'workshop', [ListPage::col('description', 'What was found'), ListPage::col('says', 'How urgent'), ...$where, ListPage::col('at', 'Found', 'time')],
                JobFinding::where('state', 'open')->whereHas('jobCard', fn ($q) => $q->seen())->with('jobCard.vehicle:id,registration', 'jobCard.customer:id,name'), $common + [
                    'map' => fn (JobFinding $f) => ['id' => $f->id, 'description' => $f->description, 'says' => JobFinding::urgencies()[$f->urgency] ?? $f->urgency, 'at' => $f->created_at->toIso8601String(),
                        'actions' => [['label' => 'Open', 'href' => route('workshop.jobs.show', [$f->job_card_id, 'tab' => 'diagnosis'])]]] + $car($f->jobCard),
                    'searchable' => ['description', 'jobCard.job_number'], 'search' => 'Finding or job…', 'empty' => 'Every finding is on a quotation, noted for later or closed.',
                ]);
        }

        return ListPage::show($request, 'workshop', [...$where, ListPage::col('name', 'Inspection'), ListPage::col('technician', 'Technician', link: 'technician'), ListPage::col('done', 'Answered'), ListPage::col('at', 'Started', 'time'), ListPage::col('finished', 'Finished', 'time')],
            JobInspection::whereHas('jobCard', fn ($q) => $q->seen())->when($show !== 'all', fn ($q) => $q->whereNull('finished_at'))->with('jobCard.vehicle:id,registration', 'jobCard.customer:id,name', 'technician:id,name'), $common + [
                'map' => fn (JobInspection $i) => ['id' => $i->id, 'name' => $i->name, 'technician' => $i->technician?->name, 'technician_id' => $i->technician_id, 'done' => collect($i->answers)->whereNotNull('answer')->count().' of '.count($i->answers),
                    'at' => $i->created_at->toIso8601String(), 'finished' => $i->finished_at?->toIso8601String(), 'actions' => [['label' => $i->finished_at ? 'Open' : 'Go on', 'href' => route('workshop.jobs.show', [$i->job_card_id, 'tab' => 'inspection'])]]] + $car($i->jobCard),
                'searchable' => ['name', 'jobCard.job_number'], 'search' => 'Inspection or job…', 'date' => 'created_at', 'empty' => 'No inspection is open. Start one on a job, under Inspection.',
            ]);
    }

    public function store(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['template_id' => ['required', 'exists:inspection_templates,id'], 'technician_id' => ['nullable', 'exists:technicians,id']], ['template_id.required' => 'Choose what to look at.']);

        return $this->tryTo($job, function () use ($job, $data) {
            $this->inspections->start($job, InspectionTemplate::findOrFail($data['template_id']), $data['technician_id'] ?? null);

            return 'Inspection started.';
        }, 'inspection');
    }

    public function update(Request $request, JobInspection $inspection): RedirectResponse
    {
        $data = $request->validate([
            'answers' => ['required', 'array', 'max:200'], 'answers.*.answer' => ['nullable', Rule::in(array_keys(JobInspection::ANSWERS))], 'answers.*.note' => ['nullable', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:1000'], 'finish' => ['boolean'],
        ]);

        return $this->tryTo($inspection->jobCard, fn () => $this->inspections->answer($inspection, $data['answers'], $data['summary'] ?? null, (bool) ($data['finish'] ?? false)), 'inspection');
    }

    public function finding(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:255'], 'urgency' => ['required', Rule::in(array_keys(JobFinding::urgencies()))]], ['description.required' => 'Write down what is wrong.']);

        return $this->tryTo($job, function () use ($job, $data) {
            $this->inspections->find($job, $data);

            return 'Written down.';
        }, 'finding');
    }

    /** The finding becomes work on the quotation, work for a later visit, or nothing. */
    public function decide(Request $request, JobFinding $finding): RedirectResponse
    {
        $data = $request->validate([
            'do' => ['required', 'in:propose,later,dismiss'], 'labour_code_id' => ['nullable', 'exists:labour_codes,id'],
            'hours' => ['required_if:do,propose', 'nullable', 'numeric', 'gte:0', 'max:999'], 'rate' => ['nullable', 'numeric', 'gte:0'],
        ], ['hours.required_if' => 'How many hours will it take?']);

        return $this->tryTo($finding->jobCard, function () use ($finding, $data) {
            if ($finding->state !== 'open') {
                throw new WorkshopException('Something was done with this finding already.', 'finding');
            }

            return match ($data['do']) {
                'propose' => $this->inspections->propose($finding, $data),
                'later' => $this->inspections->later($finding),
                'dismiss' => $this->inspections->dismiss($finding),
            };
        }, 'finding');
    }
}
