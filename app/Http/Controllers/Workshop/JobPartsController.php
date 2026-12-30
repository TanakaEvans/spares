<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\Branch;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\JobCardService;
use App\Services\JobPartsService;
use App\Services\PriceRuleService;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Parts for jobs: the storeroom's queue, and buying a part for one job. */
class JobPartsController extends Controller
{
    use StepsOnAJob;

    public function __construct(private readonly JobPartsService $parts, private readonly BranchContext $branches) {}

    public function index(): Response
    {
        $lines = $this->parts->queue($this->branches->seen());
        $levels = StockLevel::with('binLocation:id,code', 'branch:id,name')->whereIn('part_id', $lines->pluck('part_id'))->get()->groupBy('part_id');

        return Inertia::render('Workshop/Parts/Index', [
            'lines' => $lines->map(function (JobCardPart $l) use ($levels) {
                $job = $l->jobCard;
                $here = $levels->get($l->part_id)?->firstWhere('branch_id', $job->branch_id);
                $free = max(0, (float) ($here?->qty_available ?? 0)) + (float) $l->qty_kept;

                return [
                    'id' => $l->id, 'status' => $l->status, 'qty' => (float) $l->qty, 'kept' => (float) $l->qty_kept,
                    'part_id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->description, 'codes' => array_values(array_filter([$l->part?->part_number, $l->part?->barcode_ean, $l->part?->barcode_code128])),
                    'shelf' => $here?->binLocation?->code, 'on_shelf' => $free, 'enough' => $free >= (float) $l->qty,
                    'job_id' => $job->id, 'job_number' => $job->job_number, 'car' => $job->vehicle?->registration, 'car_id' => $job->vehicle_id, 'mechanic' => $job->technician?->name, 'mechanic_id' => $job->technician_id,
                    'branch' => $job->branch?->name, 'asked_by' => $l->askedBy?->name, 'asked_at' => $l->created_at->toIso8601String(), 'promised_at' => $job->neededBy()?->toIso8601String(), 'booked' => $job->status === 'booked',
                    'on_order' => $l->status === 'wanted' ? $this->parts->onItsWay($l->id) : 0.0,
                    'from_branch' => $l->transfer && in_array($l->transfer->status, ['draft', 'dispatched'], true) ? ['name' => $l->transfer->fromBranch?->name, 'sent' => $l->transfer->status === 'dispatched'] : null,
                    'others' => app(FeatureService::class)->enabled('stock.multi_branch') ? ($levels->get($l->part_id) ?? collect())->filter(fn ($s) => $s->branch_id !== $job->branch_id && (float) $s->qty_available >= (float) $l->qty - (float) $l->qty_kept)
                        ->map(fn ($s) => ['id' => $s->branch_id, 'name' => $s->branch?->name, 'qty' => (float) $s->qty_available])->values() : [],
                ];
            }),
            'storeroom' => $this->parts->storeroom($this->branches->current()->id),
            'manyBranches' => ! is_int($this->branches->seen()) && Branch::where('status', 'active')->count() > 1,
        ]);
    }

    /** The storeman gives the part to the mechanic: stock moves now. */
    public function handOver(Request $request, JobCardPart $part, JobCardService $jobs): RedirectResponse
    {
        return $this->tryTo($part->jobCard, function () use ($request, $part, $jobs) {
            $jobs->issuePart($part, $request->user()->id);

            return "{$part->description} handed over for job {$part->jobCard->job_number}.";
        });
    }

    public function order(JobCardPart $part): RedirectResponse
    {
        return $this->tryTo($part->jobCard, function () use ($part) {
            $this->parts->order($part);

            return 'It is on the list What to order, for this job.';
        });
    }

    public function askBranch(Request $request, JobCardPart $part): RedirectResponse
    {
        $from = Branch::where('status', 'active')->findOrFail($request->validate(['branch_id' => ['required', 'integer']])['branch_id']);

        return $this->tryTo($part->jobCard, function () use ($part, $from, $request) {
            $this->parts->askBranch($part, $from, $request->user()->id);

            return "{$from->name} is asked to send it.";
        });
    }

    /** Whoever asked may take it back as long as nothing is ordered; after that it needs somebody who may decide. */
    public function notNeeded(Request $request, JobCardPart $part): RedirectResponse
    {
        $by = $request->user();
        abort_unless($by->mayUse('workshop.parts.cancel-any') || ($part->status === 'requested' && $part->asked_by === $by->id), 403, 'Ask the manager to say that this part is not needed.');

        return $this->tryTo($part->jobCard, function () use ($part, $by) {
            $this->parts->notNeeded($part, $by->id);

            return 'Noted: this part is not needed.';
        });
    }

    /** The customer brings the part. */
    public function brought(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:255'], 'qty' => ['required', 'numeric', 'gt:0', 'max:9999']]);

        return $this->tryTo($job, function () use ($job, $data, $request) {
            $this->parts->brought($job, $data['description'], (float) $data['qty'], $request->user()->id);

            return 'Written on the job. The customer does not pay for this part.';
        });
    }

    /** What the window *Bought for this job* needs. */
    public function buying(JobCard $job, PricingService $pricing, SettingsService $settings): JsonResponse
    {
        $this->sameBranch($job);

        return response()->json([
            'suppliers' => Supplier::active()->orderBy('name')->get(['id', 'name']),
            'vat_rate' => $pricing->vatRate(),
            'markup' => (float) $settings->get('sales.default_markup_pct', $job->branch_id),
            'by_rule' => app(PriceRuleService::class)->today($job->branch_id)->isNotEmpty(),
        ]);
    }

    public function bought(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'line_id' => ['nullable', 'integer'], 'part_id' => ['nullable', 'exists:parts,id'],
            'description' => ['required_without_all:line_id,part_id', 'nullable', 'string', 'max:255'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'], 'supplier' => ['required_without:supplier_id', 'nullable', 'string', 'max:255'],
            'total' => ['required', 'numeric', 'gt:0', 'max:99999999'], 'with_vat' => ['required', 'boolean'], 'slip' => ['nullable', 'string', 'max:50'],
            'paid_from' => ['required', 'in:till,bank,later'], 'unit_price' => ['nullable', 'numeric', 'gte:0', 'max:99999999'],
        ], ['description.required_without_all' => 'Say what you bought.', 'supplier.required_without' => 'Say where you bought it.']);

        return $this->tryTo($job, function () use ($job, $data, $request) {
            $line = $this->parts->bought($job, $data, $request->user());

            return "{$line->description} is bought and on the job.";
        }, $data['paid_from'] === 'till' ? 'paid_from' : 'total');
    }
}
