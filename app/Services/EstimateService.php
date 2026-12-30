<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardEstimate;
use App\Models\JobCardLabour;
use App\Models\JobCardPart;
use App\Models\LabourCode;
use App\Models\VehicleAdvisedWork;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Estimate → the customer says yes or no → the work becomes real
 * (docs/product/06-workshop-pro.md §6.5). A line that is not approved is never
 * invoiced, never counted as cost and never moves stock: JobCard::labours()
 * and JobCard::parts() do not even see it.
 */
class EstimateService
{
    /** Before the work starts. */
    private const BEFORE = ['open', 'allocated', 'estimate_sent'];

    public const SAID_VIA = ['in_person', 'phone', 'whatsapp'];

    public function __construct(
        private readonly WorkshopInvoiceService $invoicing,
        private readonly SettingsService $settings,
        private readonly FeatureService $features,
        private readonly CurrencyService $currency,
        private readonly AuditLogService $audit,
    ) {}

    public function on(int $branchId): bool
    {
        return $this->features->enabled('workshop.estimates', $branchId);
    }

    // ── Where does new work go? ──────────────────────────────────────────

    /**
     * The estimate these new lines must wait on, or null when the customer has agreed to them already.
     *
     * @param  list<JobCardPart>  $parts  not saved yet
     * @param  list<JobCardLabour>  $labours  not saved yet
     * @param  bool  $ask  the mechanic wants the customer's yes, whatever the amount
     */
    public function placeFor(JobCard $job, array $parts, array $labours, bool $ask = false): ?JobCardEstimate
    {
        $parts = array_filter($parts, fn ($l) => ! $l->is_warranty);
        $labours = array_filter($labours, fn ($l) => ! $l->is_warranty);
        if (! $this->on($job->branch_id) || $job->no_charge_reason || $parts + $labours === []) {
            return null;
        }
        if (in_array($job->status, self::BEFORE, true)) {
            return $this->draft($job, 'first');
        }
        if ($ask) {
            return $this->draft($job, 'extra');
        }
        $limit = $this->limit($job);
        if ($limit === null) {
            return null;
        }
        $total = $this->agreedSoFar($job) + $this->invoicing->sum($job, collect($parts), collect($labours))['total'];

        return $total > $limit + 0.009 ? $this->draft($job, 'extra') : null;
    }

    /** The most this job may cost without asking again; null: the customer set no limit. */
    public function limit(JobCard $job): ?float
    {
        $yes = (float) JobCardEstimate::where('job_card_id', $job->id)->sum('approved_incl');
        if ($job->agreed_limit !== null) {
            return round((float) $job->agreed_limit + $yes, 2);
        }
        if ($job->agreed_by !== null || $yes <= 0) {
            return null;
        }

        return round($yes * (1 + (float) $this->settings->get('workshop.scope_growth_approval_pct', $job->branch_id) / 100), 2);
    }

    /** Everything the customer agreed to and that is still on the job, VAT included. */
    public function agreedSoFar(JobCard $job): float
    {
        return $this->invoicing->sum($job,
            $job->parts()->where('is_warranty', false)->whereNotIn('status', ['returned', 'not_needed', 'brought'])->get(),
            $job->labours()->where('is_warranty', false)->get())['total'];
    }

    /** The open estimate of this kind. One that was sent and now changes must be sent again. */
    private function draft(JobCard $job, string $kind): JobCardEstimate
    {
        $open = JobCardEstimate::where('job_card_id', $job->id)->where('kind', $kind)->whereIn('status', JobCardEstimate::OPEN)->first();
        if ($open?->status === 'sent') {
            // What the customer saw is not what it says now: the answer must be to the new revision.
            $open->update(['status' => 'draft', 'sent_at' => null, 'sent_via' => null, 'revision' => $open->revision + 1]);
            $this->backToWork($job);
        }

        return $open ?? JobCardEstimate::create(['job_card_id' => $job->id, 'kind' => $kind, 'status' => 'draft',
            'number' => $job->job_number.'-E'.(JobCardEstimate::where('job_card_id', $job->id)->count() + 1)]);
    }

    /** A part we have not on our list, or have not priced yet: a name and an amount are enough for an estimate. */
    public function addUnlisted(JobCard $job, string $description, float $qty, float $price, ?int $userId): JobCardPart
    {
        $this->assertOn($job);
        $line = new JobCardPart(['description' => $description, 'qty' => $qty, 'unit_price' => $price]);

        return DB::transaction(fn () => $job->allParts()->create(['part_id' => null, 'description' => $description, 'qty' => $qty, 'unit_price' => $price, 'asked_by' => $userId,
            'status' => 'estimate', 'approved' => false, 'estimate_id' => $this->placeFor($job, [$line], [], true)->id]));
    }

    /** Take a line off an estimate that is not decided yet; a kit goes as a whole. */
    public function removeLine(JobCardEstimate $estimate, JobCardPart|JobCardLabour $line): void
    {
        DB::transaction(function () use ($estimate, $line) {
            $estimate = $this->undecided($estimate);
            foreach ([$estimate->parts(), $estimate->labours()] as $lines) {
                $line->kit_ref ? $lines->where('kit_ref', $line->kit_ref)->delete() : ($lines->getRelated()::class === $line::class ? $lines->whereKey($line->id)->delete() : null);
            }
            if ($estimate->parts()->doesntExist() && $estimate->labours()->doesntExist()) {
                $job = $estimate->jobCard;
                $wasSent = $estimate->status === 'sent';
                $estimate->delete();
                if ($wasSent) {
                    $this->backToWork($job);
                }
            } elseif ($estimate->status === 'sent') {
                $this->draft($estimate->jobCard, $estimate->kind);
            }
        });
    }

    // ── To the customer ──────────────────────────────────────────────────

    public function sum(JobCardEstimate $estimate): array
    {
        return $this->invoicing->sum($estimate->jobCard, $estimate->parts, $estimate->labours);
    }

    public function sent(JobCardEstimate $estimate, string $via): void
    {
        DB::transaction(function () use ($estimate, $via) {
            $estimate = $this->undecided($estimate);
            $job = $estimate->jobCard;
            if (! $job->customer_id || ! $job->vehicle_id) {
                throw new WorkshopException('Add the customer and the car first.', 'estimate');
            }
            $estimate->update(['status' => 'sent', 'sent_at' => now(), 'sent_via' => $via, 'total_incl' => $this->sum($estimate)['total']]);
            if ($estimate->kind === 'first') {
                $job->update(['status' => 'estimate_sent']);
            } elseif ($job->status === 'in_progress') {
                $job->update(['status' => 'awaiting_customer']);
            }
        });
    }

    /** The words for WhatsApp: the lines, the total, and the question. */
    public function message(JobCardEstimate $estimate): string
    {
        $job = $estimate->jobCard;
        $sum = $this->sum($estimate);
        $lines = $this->grouped($estimate)->map(fn ($g) => '- '.$g['name'].': '.$this->currency->say($g['incl']))->implode("\n");

        return strtr((string) $this->settings->get('workshop.estimate_message', $job->branch_id), [
            '{customer}' => $job->customer?->name ?? '', '{car}' => $job->vehicle?->label() ?? '', '{number}' => $estimate->number,
            '{lines}' => $lines, '{total}' => $this->currency->say($sum['total']), '{business}' => app(DocumentIdentityService::class)->for($job->branch_id)['name'] ?? '',
        ]);
    }

    /**
     * What the customer chooses between: single lines, and kits as a whole.
     *
     * @return Collection<int, array{key:string, name:string, incl:float, parts:list<int>, labours:list<int>}>
     */
    public function grouped(JobCardEstimate $estimate): Collection
    {
        $out = collect();
        $sum = $this->sum($estimate);
        foreach ($sum['lines'] as $l) {
            $m = $l['model'];
            $key = ! $m->exists ? 'small' : ($m->kit_ref ? "k{$m->kit_ref}" : ($m instanceof JobCardPart ? "p{$m->id}" : "l{$m->id}"));
            $g = $out->get($key, ['key' => $key, 'name' => $m->kit_name ?: $m->description.($m instanceof JobCardPart && (float) $m->qty != 1.0 ? ' × '.(float) $m->qty : ''), 'incl' => 0.0, 'parts' => [], 'labours' => []]);
            $g['incl'] = round($g['incl'] + $l['maths']['line_total_incl'], 2);
            if ($m->exists) {
                $g[$m instanceof JobCardPart ? 'parts' : 'labours'][] = $m->id;
            }
            $out->put($key, $g);
        }

        return $out->values();
    }

    // ── The answer ───────────────────────────────────────────────────────

    /**
     * @param  list<string>  $yes  keys of grouped() the customer wants
     * @param  array{name:string, via:string, advise?:?array{description:string, priority:string}, inspection_fee?:bool}  $said
     */
    public function decide(JobCardEstimate $estimate, array $yes, array $said, ?int $userId): JobCardEstimate
    {
        return DB::transaction(function () use ($estimate, $yes, $said, $userId) {
            $estimate = $this->undecided($estimate);
            $job = $estimate->jobCard;
            if (! $job->customer_id || ! $job->vehicle_id) {
                throw new WorkshopException('Add the customer and the car first.', 'estimate');
            }
            $all = $this->grouped($estimate)->where('key', '!=', 'small');
            [$wanted, $refused] = $all->partition(fn ($g) => in_array($g['key'], $yes, true));
            $total = $this->sum($estimate)['total'];

            $parts = $estimate->parts()->whereIn('id', $wanted->flatMap(fn ($g) => $g['parts']))->get();
            $labours = $estimate->labours()->whereIn('id', $wanted->flatMap(fn ($g) => $g['labours']))->get();
            $estimate->update([
                'status' => $wanted->isEmpty() ? 'declined' : ($refused->isEmpty() ? 'approved' : 'part_approved'),
                'total_incl' => $total, 'approved_incl' => $wanted->isEmpty() ? 0 : $this->invoicing->sum($job, $parts, $labours)['total'],
                'decided_at' => now(), 'decided_via' => $said['via'], 'decided_by_name' => $said['name'], 'recorded_by' => $userId,
            ]);
            $this->refuse($estimate, $refused);
            if ($refused->isNotEmpty() && ($said['advise'] ?? null)) {
                $this->advise($job, $said['advise']['description'], $said['advise']['priority'], round($refused->sum('incl'), 2), $this->copyOf($estimate, $refused));
            }
            if ($estimate->kind === 'first') {
                $job->update(['status' => $wanted->isEmpty() ? $job->status : 'approved']);
            }
            $this->makeReal($job, $parts, $labours, $userId);
            if ($estimate->kind === 'extra') {
                $this->backToWork($job);
            } elseif ($wanted->isEmpty()) {
                $this->onlyAnEstimate($job, (bool) ($said['inspection_fee'] ?? false), $userId);
            }
            $this->audit->record('workshop.estimate_answered', $job, ['estimate' => $estimate->called(), 'total' => $total], ['answer' => $estimate->status, 'approved' => (float) $estimate->approved_incl, 'said_by' => $said['name'], 'how' => $said['via']], null, $userId, $job->branch_id);

            return $estimate;
        });
    }

    /** The customer said "go ahead" without an estimate, perhaps up to an amount. */
    public function agreed(JobCard $job, string $name, ?float $limit, ?int $userId): void
    {
        $this->assertOn($job);
        DB::transaction(function () use ($job, $name, $limit, $userId) {
            $job = $this->locked($job);
            if (! in_array($job->status, ['open', 'allocated'], true)) {
                throw new WorkshopException('This job is past that step already.', 'estimate');
            }
            if (! $job->customer_id || ! $job->vehicle_id) {
                throw new WorkshopException('Add the customer and the car first.', 'estimate');
            }
            $draft = JobCardEstimate::where('job_card_id', $job->id)->whereIn('status', JobCardEstimate::OPEN)->first();
            $parts = $draft?->parts()->get() ?? collect();
            $labours = $draft?->labours()->get() ?? collect();
            if ($limit !== null && $draft && $this->sum($draft)['total'] > $limit + 0.009) {
                throw new WorkshopException('The work on this job is already more than this amount. Send an estimate instead.', 'limit');
            }
            $job->update(['status' => 'approved', 'agreed_by' => $name, 'agreed_limit' => $limit]);
            $this->makeReal($job, $parts, $labours, $userId);
            foreach ([$parts, $labours] as $lines) {
                $lines->each(fn ($l) => $l->update(['estimate_id' => null]));
            }
            $draft?->delete(); // nothing was ever sent
            $this->audit->record('workshop.agreed_without_estimate', $job, null, ['said_by' => $name, 'limit' => $limit], null, $userId, $job->branch_id);
        });
    }

    /** May the work begin? */
    public function assertMayStart(JobCard $job): void
    {
        if (in_array($job->status, self::BEFORE, true) && ! $job->no_charge_reason && $this->on($job->branch_id)) {
            throw new WorkshopException('The customer has not agreed yet. Send the estimate, or press "Customer already agreed".', 'status');
        }
    }

    public function assertNothingOpen(JobCard $job): void
    {
        if ($open = JobCardEstimate::where('job_card_id', $job->id)->whereIn('status', JobCardEstimate::OPEN)->first()) {
            throw new WorkshopException("Estimate {$open->number} still waits for the customer's answer. Write down what the customer said, or take its lines off.", 'status');
        }
    }

    /** Work starts: without a storeman the parts that were kept aside are taken now. */
    public function started(JobCard $job, ?int $userId): void
    {
        if (app(JobPartsService::class)->storeroom($job->branch_id)) {
            return;
        }
        $job->parts()->whereNotNull('part_id')->whereIn('status', ['requested', 'arrived'])->whereColumn('qty_kept', '>=', 'qty')->get()->each(fn (JobCardPart $l) => $this->take($l, $userId));
    }

    /** The job stops: nothing waits for an answer any more. */
    public function cancelled(JobCard $job): void
    {
        foreach (JobCardEstimate::where('job_card_id', $job->id)->whereIn('status', JobCardEstimate::OPEN)->get() as $e) {
            $this->refuse($e, $this->grouped($e));
            $e->update(['status' => 'declined', 'decided_at' => now()]);
        }
    }

    // ── Work we advised ──────────────────────────────────────────────────

    public function advise(JobCard $job, string $description, string $priority, float $incl = 0, ?array $lines = null): VehicleAdvisedWork
    {
        if (! $job->vehicle_id) {
            throw new WorkshopException('Choose the car first.', 'advise');
        }

        return VehicleAdvisedWork::create(['vehicle_id' => $job->vehicle_id, 'job_card_id' => $job->id, 'description' => $description, 'priority' => $priority, 'amount_incl' => $incl, 'lines' => $lines, 'status' => 'open']);
    }

    /**
     * The customer wants it now: the same work, at the prices it was offered for.
     *
     * @return list<string> parts that must still be bought
     */
    public function takeUp(VehicleAdvisedWork $work, JobCard $job, ?int $userId): array
    {
        return DB::transaction(function () use ($work, $job, $userId) {
            $work = VehicleAdvisedWork::whereKey($work->id)->lockForUpdate()->firstOrFail();
            if ($work->status !== 'open' || $work->vehicle_id !== $job->vehicle_id) {
                throw new WorkshopException('This work is on a job already.', 'advise');
            }
            $jobs = app(JobCardService::class);
            $left = [];
            foreach ($work->lines ?? [] as $l) {
                if ($l['type'] === 'labour') {
                    $jobs->addLabour($job, $l);
                } elseif ($l['part_id'] ?? null) {
                    app(JobPartsService::class)->ask($job, $l, $userId);
                } elseif ($this->on($job->branch_id)) {
                    $this->addUnlisted($job, $l['description'], (float) $l['qty'], (float) $l['unit_price'], $userId);
                } else {
                    $left[] = $l['description']; // on no list: somebody has to buy it
                }
            }
            $work->update(['status' => 'done', 'done_job_id' => $job->id]);

            return $left;
        });
    }

    // ── Small steps ──────────────────────────────────────────────────────

    private function makeReal(JobCard $job, Collection $parts, Collection $labours, ?int $userId): void
    {
        $labours->each(fn (JobCardLabour $l) => $l->update(['approved' => true]));
        $running = in_array($job->status, ['in_progress', 'awaiting_parts', 'awaiting_customer', 'on_hold', 'quality_check'], true) && ! app(JobPartsService::class)->storeroom($job->branch_id);
        foreach ($parts as $l) {
            $l->update(['approved' => true, 'status' => 'requested']);
            if ($l->part_id) {
                app(JobPartsService::class)->keepAside($l);
                $running && $this->take($l, $userId);
            }
        }
    }

    private function take(JobCardPart $line, ?int $userId): void
    {
        try {
            app(JobCardService::class)->issuePart($line->fresh(), $userId);
        } catch (InsufficientStockException) {
            // It stays asked for: the job page offers to order or buy it.
            $line->refresh();
        }
    }

    private function refuse(JobCardEstimate $estimate, Collection $groups): void
    {
        $estimate->parts()->whereIn('id', $groups->flatMap(fn ($g) => $g['parts']))->update(['status' => 'declined']);
    }

    private function copyOf(JobCardEstimate $estimate, Collection $groups): array
    {
        return [
            ...$estimate->labours()->whereIn('id', $groups->flatMap(fn ($g) => $g['labours']))->get()
                ->map(fn ($l) => ['type' => 'labour', 'labour_code_id' => $l->labour_code_id, 'description' => $l->description, 'hours' => (float) $l->hours, 'rate' => (float) $l->rate] + ($l->outside_by ? ['outside_by' => $l->outside_by, 'cost' => (float) $l->cost] : [])),
            ...$estimate->parts()->whereIn('id', $groups->flatMap(fn ($g) => $g['parts']))->get()
                ->map(fn ($l) => ['type' => 'part', 'part_id' => $l->part_id, 'description' => $l->description, 'qty' => (float) $l->qty, 'unit_price' => $l->amount_excl !== null ? round((float) $l->amount_excl / (float) $l->qty, 2) : (float) $l->unit_price]),
        ];
    }

    /** Nothing is repaired: charge the inspection and make the invoice, or stop the job. */
    private function onlyAnEstimate(JobCard $job, bool $fee, ?int $userId): void
    {
        $code = $fee ? $this->inspectionFee($job->branch_id) : null;
        if ($fee && ! $code) {
            throw new WorkshopException('Choose the inspection fee under Settings, Workshop first.', 'inspection_fee');
        }
        $jobs = app(JobCardService::class);
        if (! $code) {
            $jobs->transition($job, 'cancelled', $userId);

            return;
        }
        $job->update(['status' => 'in_progress', 'started_at' => now()]);
        $jobs->addLabour($job, ['labour_code_id' => $code->id, 'estimate_id' => null]);
        $jobs->transition($job, 'completed', $userId);
    }

    public function inspectionFee(int $branchId): ?LabourCode
    {
        $code = trim((string) $this->settings->get('workshop.inspection_fee_code', $branchId));

        return $code === '' ? null : LabourCode::active()->where('code', $code)->first();
    }

    private function backToWork(JobCard $job): void
    {
        $waiting = JobCardEstimate::where('job_card_id', $job->id)->where('status', 'sent')->exists();
        if ($job->status === 'estimate_sent') {
            $job->update(['status' => $job->technician_id ? 'allocated' : 'open']);
        } elseif ($job->status === 'awaiting_customer' && ! $waiting) {
            $job->update(['status' => $job->parts()->where('status', 'wanted')->exists() ? 'awaiting_parts' : 'in_progress']);
        }
    }

    private function undecided(JobCardEstimate $estimate): JobCardEstimate
    {
        $estimate = JobCardEstimate::whereKey($estimate->id)->lockForUpdate()->firstOrFail();
        if (! $estimate->isOpen()) {
            throw new WorkshopException("The customer's answer to this estimate is written down already.", 'estimate');
        }
        $estimate->setRelation('jobCard', $this->locked($estimate->jobCard));

        return $estimate;
    }

    private function locked(JobCard $job): JobCard
    {
        return JobCard::withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->firstOrFail();
    }

    private function assertOn(JobCard $job): void
    {
        if (in_array($job->status, ['completed', ...JobCard::OVER], true)) {
            throw new WorkshopException('This job is finished. Nothing can be added to it.', 'estimate');
        }
        if (! $this->on($job->branch_id) || $job->no_charge_reason) {
            throw new WorkshopException($job->no_charge_reason ? 'This job is free of charge. It needs no estimate.' : 'Estimates are switched off for this workshop.', 'estimate');
        }
    }
}
