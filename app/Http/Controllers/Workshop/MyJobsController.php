<?php

namespace App\Http\Controllers\Workshop;

use App\Exceptions\DomainException;
use App\Exceptions\UnpricedPartException;
use App\Exceptions\WorkshopException;
use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\StockLevel;
use App\Models\Technician;
use App\Services\BranchContext;
use App\Services\ClockingService;
use App\Services\EstimateService;
use App\Services\JobNoteService;
use App\Services\JobPartsService;
use App\Services\LateJobs;
use App\Services\PricingService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The mechanics' own screen (§6.6): a phone, or one tablet on the wall for everybody.
 * Who is standing in front of it is kept in the session, and only for a short while.
 * No prices are ever sent to this screen.
 */
class MyJobsController extends Controller
{
    private const WHO = 'workshop.mechanic';

    /** Minutes until a shared tablet forgets who it was. */
    private const FORGET_AFTER = 5;

    private const SHOWN = ['open', 'allocated', 'estimate_sent', 'approved', 'in_progress', 'awaiting_parts', 'awaiting_customer', 'on_hold', 'quality_check'];

    public function __construct(private readonly ClockingService $clock, private readonly BranchContext $branches) {}

    public function index(Request $request, LateJobs $late): Response
    {
        $who = $this->who($request);
        if (! $who) {
            return Inertia::render('Workshop/MyJobs', ['who' => null, 'mechanics' => $this->here()->whereNotNull('pin')->orderBy('name')->get(['id', 'name'])]);
        }
        $running = $this->clock->running($who);
        $jobs = $this->jobs($who)->with('vehicle.make:id,name', 'vehicle.model:id,name', 'customer:id,name', 'labours', 'parts.part:id,part_number', 'photosAndNotes.technician:id,name', 'photosAndNotes.user:id,name')
            ->orderByRaw('technician_id IS NULL')->orderByRaw('promised_at IS NULL')->orderBy('promised_at')->orderBy('id')->limit(60)->get();

        return Inertia::render('Workshop/MyJobs', [
            'who' => $who->only(['id', 'name']),
            'own' => $this->own($request)?->id === $who->id,
            'forgetAfter' => self::FORGET_AFTER,
            'day' => $this->clock->today($who)?->started_at->toIso8601String(),
            'running' => $running ? ['job_id' => $running->job_card_id, 'since' => $running->clock_on->toIso8601String()] : null,
            'jobs' => $jobs->map(fn (JobCard $j) => [
                'id' => $j->id, 'job_number' => $j->job_number, 'status' => $j->status, 'mine' => $j->technician_id === $who->id,
                'plate' => $j->vehicle?->registration, 'car' => trim(($j->vehicle?->make?->name ?? '').' '.($j->vehicle?->model?->name ?? '')), 'customer' => $j->customer?->name,
                'fault' => $j->reported_fault, 'promised_at' => $j->promised_at?->toIso8601String(), 'light' => $late->light($j),
                'may_start' => $j->status === 'in_progress' || ($j->canTransitionTo('in_progress') && ! ($this->needsYes($j))),
                'work' => $j->labours->map(fn ($l) => $l->outside_by ? ['text' => "{$l->description} ({$l->outside_by} does this)", 'hours' => 0] : ['text' => $l->description, 'hours' => (float) $l->hours])->values(),
                'parts' => $j->parts->whereNotIn('status', ['not_needed', 'returned'])->map(fn ($p) => ['id' => $p->id, 'text' => $p->description, 'number' => $p->part?->part_number, 'qty' => (float) $p->qty, 'status' => $p->status])->values(),
                'notes' => $j->photosAndNotes->map->forPage()->values(),
            ]),
        ]);
    }

    public function enter(Request $request): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['required', 'integer'], 'pin' => ['required', 'digits:4']], ['pin.digits' => 'A PIN has 4 numbers.']);
        $who = $this->here()->findOrFail($data['technician_id']);
        try {
            $this->clock->checkPin($who, $data['pin']);
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }
        $this->remember($request, $who);

        return redirect()->route('workshop.my-jobs.index');
    }

    public function leave(Request $request): RedirectResponse
    {
        $request->session()->forget(self::WHO);

        return redirect()->route('workshop.my-jobs.index');
    }

    public function day(Request $request): RedirectResponse
    {
        $start = $request->validate(['at' => ['required', 'in:start,end']])['at'] === 'start';

        return $this->tryAs($request, null, function (Technician $who) use ($start, $request) {
            $start ? $this->clock->startDay($who) : $this->clock->endDay($who);
            if (! $start) {
                $request->session()->forget(self::WHO);
            }

            return $start ? "Good day, {$who->name}." : "Goodbye, {$who->name}.";
        });
    }

    public function start(Request $request, JobCard $job): RedirectResponse
    {
        return $this->tryAs($request, $job, function (Technician $who) use ($job, $request) {
            $this->clock->start($job, $who, $request->user()->id);

            return 'The clock is running.';
        });
    }

    public function pause(Request $request, JobCard $job): RedirectResponse
    {
        $why = $request->validate(['reason' => ['required', Rule::in(array_keys(ClockingService::STOPS))]])['reason'];

        return $this->tryAs($request, $job, function (Technician $who) use ($job, $why, $request) {
            $this->clock->pause($job, $who, $why, $request->user()->id);

            return 'Stopped.';
        });
    }

    public function finish(Request $request, JobCard $job): RedirectResponse
    {
        $note = $request->validate(['work_done' => ['nullable', 'string', 'max:2000']])['work_done'] ?? null;

        return $this->tryAs($request, $job, function (Technician $who) use ($job, $note, $request) {
            $this->clock->finish($job, $who, $request->user()->id);
            if ($note) {
                $job->fresh()->update(['work_done' => trim(($job->work_done ? $job->work_done."\n" : '').$note)]);
            }

            return 'Finished. Well done.';
        });
    }

    /** Something is wrong that nobody asked for: words, a photo, or both. */
    public function found(Request $request, JobCard $job, JobNoteService $notes): RedirectResponse
    {
        $data = $request->validate(['text' => ['nullable', 'string', 'max:1000'], 'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], ['photo.max' => 'This photo is too large.']);

        return $this->tryAs($request, $job, function (Technician $who) use ($job, $data, $request, $notes) {
            $notes->add($job, 'work', $data['text'] ?? null, $request->file('photo'), true, $who, $request->user()->id);

            return 'Sent to the office.';
        });
    }

    /** What fits this car comes first. Numbers and names only: a mechanic does not see prices here. */
    public function parts(Request $request, JobCard $job): JsonResponse
    {
        $this->mayTouch($this->who($request) ?? abort(403), $job);
        $q = trim((string) $request->query('q', ''));
        $car = $job->vehicle;
        $fits = $car?->make_id ? Part::active()->whereHas('fitments', fn ($f) => $f->forVehicle($car->make_id, $car->model_id, $car->variant_id, $car->year)) : null;
        $first = $fits ? $fits->when(mb_strlen($q) >= 2, fn ($x) => $x->search($q))->orderBy('description')->limit(12)->get() : collect();
        $rest = mb_strlen($q) >= 2 ? Part::search($q)->active()->whereNotIn('id', $first->pluck('id'))->limit(12)->get() : collect();
        $free = StockLevel::where('branch_id', $job->branch_id)->whereIn('part_id', $first->concat($rest)->pluck('id'))->get()->keyBy('part_id');

        return response()->json(['parts' => $first->map(fn ($p) => [$p, true])->concat($rest->map(fn ($p) => [$p, false]))->map(fn ($r) => [
            'id' => $r[0]->id, 'number' => $r[0]->part_number, 'text' => $r[0]->description, 'fits' => $r[1], 'here' => (float) ($free->get($r[0]->id)?->qty_available ?? 0),
        ])->values()]);
    }

    public function needPart(Request $request, JobCard $job, PricingService $pricing, EstimateService $estimates, JobNoteService $notes): RedirectResponse
    {
        $data = $request->validate(['part_id' => ['nullable', 'exists:parts,id'], 'text' => ['required_without:part_id', 'nullable', 'string', 'max:255'], 'qty' => ['required', 'numeric', 'gt:0', 'max:999']], ['text.required_without' => 'Choose a part, or write what you need.']);

        return $this->tryAs($request, $job, function (Technician $who) use ($job, $data, $request, $pricing, $estimates, $notes) {
            $by = $request->user()->id;
            if (empty($data['part_id'])) {
                if ($estimates->on($job->branch_id)) { // it needs a price and the customer's yes first: that is for the office
                    $notes->add($job, 'work', "Part needed: {$data['qty']} × {$data['text']}", null, true, $who, $by);

                    return 'Sent to the office. They ask the customer.';
                }
                app(JobPartsService::class)->askUnlisted($job, $data['text'], (float) $data['qty'], $by);

                return 'Asked for. The office buys it.';
            }
            $part = Part::findOrFail($data['part_id']);
            try {
                $price = round($pricing->priceFor($part, $job->customer, $job->branch_id), 2);
            } catch (UnpricedPartException) {
                $price = 0.0;
            }
            [$line, $waiting] = app(JobPartsService::class)->ask($job, ['part_id' => $part->id, 'qty' => (float) $data['qty'], 'unit_price' => $price], $by);

            return match (true) {
                $line->status === 'estimate' => 'Sent to the office. They ask the customer first.',
                $line->status === 'issued' => 'Take it from the shelf. It is on the job.',
                $waiting !== null, (float) $line->qty_kept < (float) $line->qty => 'Asked for. There is not enough on the shelf, so it must be ordered.',
                default => 'Asked for. The storeroom gives it to you.',
            };
        });
    }

    // ── Who is it, and may they? ─────────────────────────────────────────

    /** A mechanic with a login of their own needs no PIN. */
    private function own(Request $request): ?Technician
    {
        return Technician::active()->where('user_id', $request->user()->id)->first();
    }

    private function who(Request $request): ?Technician
    {
        if ($own = $this->own($request)) {
            return $own;
        }
        $kept = $request->session()->get(self::WHO);
        if (! $kept || $kept['until'] < now()->timestamp) {
            $request->session()->forget(self::WHO);

            return null;
        }
        $who = $this->here()->find($kept['id']);
        if ($who && ! $request->isMethod('GET')) {
            $this->remember($request, $who); // still busy here
        }

        return $who;
    }

    private function remember(Request $request, Technician $who): void
    {
        $request->session()->put(self::WHO, ['id' => $who->id, 'until' => now()->addMinutes(self::FORGET_AFTER)->timestamp]);
    }

    private function here()
    {
        $branch = $this->branches->current()->id;

        return Technician::active()->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch));
    }

    /** Mine, and those of nobody at this branch. */
    private function jobs(Technician $who)
    {
        return JobCard::where('branch_id', $who->branch_id ?? $this->branches->current()->id)->whereIn('status', self::SHOWN)
            ->where(fn ($q) => $q->where('technician_id', $who->id)->orWhereNull('technician_id')->orWhereHas('timeLogs', fn ($l) => $l->where('technician_id', $who->id)->whereNull('clock_off')));
    }

    private function mayTouch(Technician $who, JobCard $job): void
    {
        abort_unless($this->jobs($who)->whereKey($job->id)->exists(), 403, 'This job is not on your list.');
    }

    private function needsYes(JobCard $job): bool
    {
        return in_array($job->status, ['open', 'allocated', 'estimate_sent'], true) && ! $job->no_charge_reason && app(EstimateService::class)->on($job->branch_id);
    }

    /** @param  Closure(Technician): string  $do */
    private function tryAs(Request $request, ?JobCard $job, Closure $do): RedirectResponse
    {
        $who = $this->who($request);
        if (! $who) {
            return redirect()->route('workshop.my-jobs.index')->withErrors(['pin' => 'Choose your name again.']);
        }
        if ($job) {
            $this->mayTouch($who, $job);
        }
        try {
            return redirect()->route('workshop.my-jobs.index')->with('success', $do($who));
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field === 'text' || $e->field === 'photo' ? $e->field : 'clock' => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors(['clock' => $e->userMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['clock' => $e->getMessage()]);
        }
    }
}
