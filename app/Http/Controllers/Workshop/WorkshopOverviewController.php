<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use App\Models\JobFinding;
use App\Models\WorkshopBay;
use App\Services\BookingService;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\JobPartsService;
use App\Services\LateJobs;
use App\Services\WorkshopQueues;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** All jobs in one view, what happened, and the desk where cars come in. */
class WorkshopOverviewController extends Controller
{
    public function dashboard(Request $request, WorkshopQueues $queues, LateJobs $late, JobPartsService $parts, BranchContext $branches, BookingService $bookings, FeatureService $features): Response
    {
        $here = JobCard::seen()->whereIn('status', LateJobs::BUSY)->with('customer:id,name', 'vehicle:id,registration', 'technician:id,name', 'bay:id,name')->orderByRaw('promised_at IS NULL')->orderBy('promised_at')->orderBy('id')->get();
        $lights = $here->groupBy(fn (JobCard $j) => $late->light($j) ?? 'none');
        $booked = $features->enabled('workshop.bookings', $branches->forFeatures()) ? $bookings->day(today())->where('status', 'booked') : collect();
        $tile = fn (string $label, int $value, string $route, ?string $tone = null, array $params = []) => ['label' => $label, 'value' => $value, 'route' => $route, 'params' => $params, 'tone' => $value > 0 ? $tone : null];

        return Inertia::render('Overview', [
            'menu' => 'workshop',
            'tiles' => [
                $tile('Cars still to come today', $booked->count(), 'workshop.reception'),
                $tile('Cars in the workshop', $here->count(), 'workshop.board'),
                $tile('Late', $lights->get('late')?->count() ?? 0, 'workshop.board', 'red'),
                $tile('Findings not on a quotation', JobFinding::where('state', 'open')->whereHas('jobCard', fn ($q) => $q->seen())->count(), 'workshop.inspections.index', 'amber'),
                $tile('Waiting for the customer', $here->whereIn('status', ['estimate_sent', 'awaiting_customer'])->count(), 'workshop.estimates.waiting', 'amber'),
                $tile('Parts that jobs wait for', $parts->queue($branches->seen())->count(), 'workshop.parts.index', 'amber'),
                $tile('Quality control', $queues->quality()->count(), 'workshop.quality', 'amber'),
                $tile('Ready, not collected', $queues->ready()->count(), 'workshop.ready', 'emerald'),
            ],
            'lists' => [
                ['title' => 'Promised first', 'empty' => 'No car is in the workshop.', 'more' => ['label' => 'All job cards', 'route' => 'workshop.jobs.index'],
                    'columns' => [ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('technician', 'Technician', link: 'technician'), ListPage::col('bay', 'Bay'), ListPage::col('promised', 'Promised', 'time'), ListPage::col('status', 'Status', 'status')],
                    'rows' => $here->take(10)->map(fn (JobCard $j) => $queues->row($j))->values()],
                ['title' => 'Bays', 'empty' => 'No bays yet. Add them under Workshop Configuration.', 'more' => ['label' => 'Workshop bays', 'route' => 'workshop.bays.index'],
                    'columns' => [ListPage::col('bay', 'Bay'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle')],
                    'rows' => WorkshopBay::seen()->where('is_active', true)->with('jobs.vehicle:id,registration')->orderBy('name')->get()->map(fn (WorkshopBay $b) => ['id' => $b->id, 'bay' => $b->name, 'job_number' => $b->jobs->first()?->job_number ?? 'Free', 'job_number_id' => $b->jobs->first()?->id, 'plate' => $b->jobs->first()?->vehicle?->registration, 'plate_id' => $b->jobs->first()?->vehicle_id])],
                ['title' => 'What happened last', 'empty' => 'Nothing yet.', 'more' => ['label' => 'All activity', 'route' => 'workshop.activity'],
                    'columns' => [ListPage::col('at', 'When', 'time'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('text', 'What')],
                    'rows' => $this->events()->limit(8)->get()->map($this->event(...))],
            ],
        ]);
    }

    public function activity(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'workshop', [
            ListPage::col('at', 'When', 'time'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('text', 'What happened'), ListPage::col('by', 'Who'),
        ], $this->events(), ['map' => $this->event(...), 'searchable' => ['text', 'jobCard.job_number', 'user.name'], 'search' => 'Job, words or person…', 'date' => 'created_at', 'sort' => ['id' => 'desc'],
            'empty' => 'Nothing yet. Every step of a job is written down here by itself.']);
    }

    /** The desk: who is expected, who just came, and what is still missing for them. */
    public function reception(Request $request, WorkshopQueues $queues, BookingService $bookings, BranchContext $branches, FeatureService $features): Response
    {
        $may = fn (string $r) => $request->user()->hasRouteAccess($r) && $features->routeOpen($r, $branches->forFeatures());
        $came = JobCard::seen()->whereIn('status', LateJobs::BUSY)->where(fn ($q) => $q->fromDay('arrived_at', today())->orWhere(fn ($x) => $x->whereNull('arrived_at')->fromDay('created_at', today()))->orWhereNull('vehicle_id')->orWhereNull('customer_id'))
            ->with('customer:id,name', 'vehicle:id,registration', 'technician:id,name', 'check', 'inspections:id,job_card_id')->latest('id')->limit(100)->get();

        return Inertia::render('Overview', [
            'menu' => 'workshop',
            'buttons' => array_values(array_filter([
                $may('workshop.jobs.create') ? ['label' => 'A car is here: book it in', 'route' => 'workshop.jobs.create', 'main' => true] : null,
                $may('workshop.bookings.create') ? ['label' => 'Make an appointment', 'route' => 'workshop.bookings.create'] : null,
                $may('workshop.vehicles.create') ? ['label' => 'Register a vehicle', 'route' => 'workshop.vehicles.create'] : null,
            ])),
            'lists' => array_values(array_filter([
                $may('workshop.bookings.index') ? ['title' => 'Expected today', 'empty' => 'Nobody else is booked for today.', 'more' => ['label' => 'Calendar', 'route' => 'workshop.bookings.index'],
                    'columns' => [ListPage::col('comes', 'Time', 'time'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('fault', 'What for'), ListPage::col('job_number', 'Job', link: 'job')],
                    'rows' => $bookings->day(today())->where('status', 'booked')->concat($bookings->forgotten())->map(fn (JobCard $j) => $queues->row($j) + ['actions' => $may('workshop.bookings.here') ? [['label' => 'Car is here', 'url' => route('workshop.bookings.here', $j)]] : []])->values()] : null,
                ['title' => 'Came today, or not complete', 'empty' => 'No car came in today yet.',
                    'columns' => [ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('fault', 'What for'), ListPage::col('next', 'Next')],
                    'rows' => $came->map(fn (JobCard $j) => $queues->row($j) + ['next' => match (true) {
                        ! $j->vehicle_id || ! $j->customer_id => 'Choose the customer and the car',
                        $j->inspections->isEmpty() => 'Start an inspection, or write the quotation',
                        default => 'Go on with the job',
                    }, 'actions' => [['label' => 'Open', 'href' => route('workshop.jobs.show', [$j, 'tab' => $j->vehicle_id && $j->inspections->isEmpty() ? 'inspection' : 'overview'])]]])->values()],
            ])),
        ]);
    }

    private function events()
    {
        return JobCardEvent::whereHas('jobCard', fn ($q) => $q->seen())->with('jobCard:id,job_number,vehicle_id', 'jobCard.vehicle:id,registration', 'user:id,name')->latest('id');
    }

    private function event(JobCardEvent $e): array
    {
        return ['id' => $e->id, 'at' => $e->created_at->toIso8601String(), 'text' => $e->text, 'by' => $e->user?->name ?? 'By itself',
            'job_number' => $e->jobCard->job_number, 'job_number_id' => $e->job_card_id, 'plate' => $e->jobCard->vehicle?->registration, 'plate_id' => $e->jobCard->vehicle_id];
    }
}
