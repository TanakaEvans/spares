<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\JobCardPart;
use App\Models\Kit;
use App\Models\LabourCode;
use App\Models\Part;
use App\Support\Books;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Job card lifecycle, labour and parts requisition (Modules 4.1/4.4).
 * Parts leave stock at ISSUE (JOB_CARD_OUT) with COGS booked then; the
 * invoice later recognises revenue only (WorkshopInvoiceService).
 */
class JobCardService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly StockLedgerService $stock,
        private readonly GlPostingService $gl,
        private readonly CarHistoryService $history,
        private readonly AuditLogService $audit,
    ) {}

    public function create(int $branchId, array $data, ?int $userId = null): JobCard
    {
        $this->history->assertKilometres($data['vehicle_id'] ?? null, $data['odometer_in'] ?? null, $data['odometer_reason'] ?? null);

        return DB::transaction(function () use ($branchId, $data, $userId) {
            return JobCard::create([
                'job_number' => $this->sequences->next('job_card', $branchId),
                'branch_id' => $branchId,
                'status' => 'open',
                'customer_id' => $data['customer_id'] ?? null,
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'reported_fault' => $data['reported_fault'] ?? null,
                'odometer_in' => $data['odometer_in'] ?? null,
                'odometer_reason' => $data['odometer_reason'] ?? null,
                'promised_at' => $data['promised_at'] ?? null,
                'authorisation_required' => $data['authorisation_required'] ?? false,
                'opened_by' => $userId,
            ]);
        });
    }

    /** Move through the status machine (JobCard::FLOW). */
    public function transition(JobCard $job, string $to, ?int $userId = null): JobCard
    {
        if (! $job->canTransitionTo($to)) {
            throw new InvalidArgumentException("Cannot move job {$job->job_number} from {$job->status} to {$to}.");
        }

        // A job may not leave 'open' without a customer and vehicle.
        if ($job->status === 'open' && $to !== 'cancelled' && (! $job->customer_id || ! $job->vehicle_id)) {
            throw new InvalidArgumentException('Add the customer and the car before starting the job.');
        }

        $estimates = app(EstimateService::class);
        if ($to === 'in_progress') {
            $estimates->assertMayStart($job);
        }
        if ($to === 'completed') {
            $estimates->assertNothingOpen($job);
            app(JobCheckService::class)->assertChecked($job);
        }
        if (in_array($to, ['cancelled', 'no_show'], true) && app(JobDepositService::class)->held($job) > 0) {
            throw new WorkshopException('Give the deposit back first.', 'status');
        }

        if ($to === 'completed' && ($open = $job->parts()->whereIn('status', JobCardPart::WAITING)->count()) > 0) {
            throw new WorkshopException($open === 1 ? 'One part was asked for but not handed over. Take it, or say that it is not needed.' : "{$open} parts were asked for but not handed over. Take them, or say that they are not needed.", 'status');
        }

        $updates = ['status' => $to];
        if ($to === 'in_progress' && $job->started_at === null) {
            $updates['started_at'] = now();
        }
        if ($to === 'completed') {
            $updates['completed_at'] = now();
        }

        $before = $job->status;
        DB::transaction(function () use ($job, $updates, $to, $before, $estimates, $userId) {
            $job->update($updates);
            if ($to !== 'in_progress') {
                app(ClockingService::class)->jobStopped($job, $to);
            }
            if ($to === 'in_progress' && in_array($before, ['open', 'allocated', 'approved'], true)) {
                $estimates->started($job, $userId);
            }
            if (in_array($to, ['cancelled', 'no_show'], true)) {
                app(JobPartsService::class)->release($job);
                $estimates->cancelled($job);
            }
            if ($to === 'closed') {
                $this->history->finished($job);
            }
        });

        return $job;
    }

    /** The car is back for the same problem as an earlier job, or it is not. */
    public function answerComeback(JobCard $job, bool $same): void
    {
        $job->update(['comeback_of_id' => $same ? $this->history->possibleComeback($job)?->id : null, 'comeback_answered' => true]);
    }

    /** The customer pays nothing for this job (or pays again, with an empty reason). */
    public function noCharge(JobCard $job, ?string $reason, ?int $userId = null): void
    {
        if (in_array($job->status, JobCard::OVER, true)) {
            throw new WorkshopException('This job is already finished.');
        }
        $before = $job->no_charge_reason;
        $job->update(['no_charge_reason' => trim((string) $reason) ?: null]);
        $this->audit->record('workshop.no_charge', $job, ['reason' => $before], ['reason' => $job->no_charge_reason], $job->no_charge_reason, $userId, $job->branch_id);
    }

    public function assignTechnician(JobCard $job, int $technicianId): JobCard
    {
        $job->update(['technician_id' => $technicianId]);
        if ($job->status === 'open' && $job->customer_id && $job->vehicle_id) {
            $this->transition($job, 'allocated');
        }

        return $job;
    }

    // ── Labour ───────────────────────────────────────────────────────────

    public function addLabour(JobCard $job, array $data): JobCard
    {
        $code = isset($data['labour_code_id']) ? LabourCode::find($data['labour_code_id']) : null;
        $hours = (float) ($data['hours'] ?? $code?->standard_hours ?? 0);
        $rate = (float) ($data['rate'] ?? ($code ? $code->resolveRate($job->vehicle?->make_id, $job->vehicle?->model_id) : 0));

        // Costing uses the assigned technician's internal cost rate.
        $costRate = (float) ($job->technician?->cost_rate ?? 0);

        $line = new JobCardLabour([
            'labour_code_id' => $code?->id,
            'technician_id' => isset($data['outside_by']) ? null : ($data['technician_id'] ?? $job->technician_id),
            'outside_by' => $data['outside_by'] ?? null, 'supplier_id' => $data['supplier_id'] ?? null,
            'description' => $data['description'] ?? $code?->description ?? 'Labour',
            'hours' => $hours,
            'rate' => $rate,
            'line_total' => round($hours * $rate, 2),
            'cost' => isset($data['outside_by']) ? round((float) ($data['cost'] ?? 0), 2) : round($hours * $costRate, 2),
            'is_warranty' => $data['is_warranty'] ?? false,
        ] + array_intersect_key($data, array_flip(['kit_id', 'kit_ref', 'kit_name'])));
        $line->estimate_id = array_key_exists('estimate_id', $data) ? $data['estimate_id'] : app(EstimateService::class)->placeFor($job, [], [$line], (bool) ($data['ask'] ?? false))?->id;
        $line->approved = $line->estimate_id === null;
        $job->allLabours()->save($line);

        return $job->fresh('labours');
    }

    public function removeLabour(JobCard $job, int $labourId): void
    {
        $line = $job->labours()->whereKey($labourId)->first();
        if ($line?->billCame()) {
            throw new WorkshopException("Their bill {$line->expense->expense_number} is in the books. Cancel that expense first.", 'part');
        }
        $line?->delete();
    }

    // ── Parts requisition ────────────────────────────────────────────────

    public function requestPart(JobCard $job, array $data): JobCardPart
    {
        $part = Part::findOrFail($data['part_id']);

        $estimate = $data['estimate_id'] ?? null;

        return $job->allParts()->create([
            'estimate_id' => $estimate, 'approved' => $estimate === null,
            'part_id' => $part->id,
            'description' => $data['description'] ?? $part->description,
            'qty' => (float) $data['qty'],
            'unit_price' => (float) ($data['unit_price'] ?? 0),
            'status' => $estimate === null ? 'requested' : 'estimate',
            'is_warranty' => $data['is_warranty'] ?? false,
        ] + array_intersect_key($data, array_flip(['kit_id', 'kit_ref', 'kit_name', 'kit_swapped', 'amount_excl', 'amount_vat', 'asked_by'])));
    }

    /**
     * Add a part and take it off the shelf in one step. When it cannot be taken
     * (not enough stock) the part stays on the job as requested.
     *
     * @return array{0: JobCardPart, 1: ?string} the line, and why it is still waiting
     */
    public function addPart(JobCard $job, array $data, ?int $userId = null): array
    {
        $line = $this->requestPart($job, $data);
        try {
            return [$this->issuePart($line, $userId), null];
        } catch (InsufficientStockException $e) {
            return [$line->fresh(), $e->userMessage()];
        }
    }

    /**
     * Add a kit: its parts, taken from stock now, and its labour.
     *
     * @return list<string> parts that could not be taken yet
     */
    public function addKit(JobCard $job, Kit $kit, string $level, float $qty, array $picks, ?int $userId = null, bool $ask = false): array
    {
        $kits = app(KitService::class);
        $ref = Str::lower(Str::random(10));

        return DB::transaction(function () use ($job, $kit, $level, $qty, $picks, $userId, $kits, $ref, $ask) {
            $waiting = [];
            $parts = array_map(fn ($l) => ['unit_price' => round($l['fixed']['excl'] / $l['qty'], 2), 'amount_excl' => $l['fixed']['excl'], 'amount_vat' => $l['fixed']['vat']] + $l,
                $kits->explode($kit, $job->branch_id, $job->customer, $ref, $level, $qty, $picks));
            $labour = $kits->workOut($kit, $job->branch_id, $job->customer, $level, $qty, $picks)['labour'];
            // The kit goes on an estimate as a whole, or not at all.
            $estimate = app(EstimateService::class)->placeFor($job, array_map(fn ($l) => new JobCardPart(array_intersect_key($l, array_flip(['part_id', 'qty', 'unit_price', 'amount_excl', 'amount_vat']))), $parts),
                array_map(function ($l) use ($job) {
                    $code = LabourCode::find($l['labour_code_id']);
                    $rate = (float) ($code?->resolveRate($job->vehicle?->make_id, $job->vehicle?->model_id) ?? 0);

                    return new JobCardLabour(['hours' => $l['hours'], 'rate' => $rate, 'line_total' => round((float) $l['hours'] * $rate, 2), 'kit_id' => $l['kit_id'] ?? 0]);
                }, $labour), $ask)?->id;
            foreach ($parts as $l) {
                [$part, $why] = app(JobPartsService::class)->ask($job, ['estimate_id' => $estimate] + $l, $userId);
                if ($why) {
                    $waiting[] = $part->part->part_number;
                }
            }
            foreach ($labour as $l) {
                $this->addLabour($job, ['estimate_id' => $estimate, 'labour_code_id' => $l['labour_code_id'], 'description' => $l['description'], 'hours' => $l['hours'],
                    'kit_id' => $kit->id, 'kit_ref' => $ref, 'kit_name' => $kit->name]);
            }

            return $waiting;
        });
    }

    /** Issue a requested part to the job: JOB_CARD_OUT + COGS (DR 5100 / CR 1310). */
    public function issuePart(JobCardPart $line, ?int $userId = null): JobCardPart
    {
        if (! in_array($line->status, JobCardPart::WAITING, true)) {
            throw new InvalidArgumentException('Only requested parts can be issued.');
        }
        if (! $line->part_id) {
            throw new WorkshopException('This part is not on our list. Write down where you bought it.', 'part');
        }

        if ($line->jobCard->status === 'booked') {
            throw new WorkshopException('The car is not here yet. The part stays kept aside.', 'part');
        }

        return DB::transaction(function () use ($line, $userId) {
            $job = $line->jobCard;
            app(JobPartsService::class)->letGo($line); // it was kept aside for this job

            $entry = $this->stock->post(
                $line->part_id, $job->branch_id, 'JOB_CARD_OUT',
                (float) $line->qty, null,
                JobCard::class, $job->id, "Issued to {$job->job_number}", $userId,
            );

            $cost = round((float) $line->qty * (float) $entry->unit_cost, 2);

            // Warranty parts are recovered from the supplier, not expensed to us.
            if (! $line->is_warranty && $cost > 0) {
                $journal = $this->gl->post(
                    journalType: 'adjustment',
                    date: now(),
                    description: "Parts issued to {$job->job_number}",
                    lines: [
                        ['account' => Books::COST_OF_SALES, 'debit' => $cost, 'credit' => 0, 'description' => 'Job parts cost'],
                        ['account' => Books::STOCK, 'debit' => 0, 'credit' => $cost, 'description' => 'Stock issued to job'],
                    ],
                    reference: $job->job_number,
                    sourceType: JobCardPart::class,
                    sourceId: $line->id,
                    branch: $job->branch_id,
                    userId: $userId,
                    fromSubLedger: true,
                );
            }

            $line->update([
                'status' => 'issued',
                'unit_cost' => (float) $entry->unit_cost,
                'issued_by' => $userId,
                'issued_at' => now(),
            ]);
            // The last part the job waited for: the work can go on.
            if ($job->status === 'awaiting_parts' && ! $job->parts()->whereIn('status', JobCardPart::WAITING)->exists()) {
                $job->update(['status' => 'in_progress']);
            }

            return $line->fresh();
        });
    }

    /** Return an unused issued part: RETURN_IN + reverse the cost (DR 1310 / CR 5100). */
    public function returnPart(JobCardPart $line, ?int $userId = null): JobCardPart
    {
        if ($line->status !== 'issued') {
            throw new InvalidArgumentException('Only issued parts can be returned.');
        }

        return DB::transaction(function () use ($line, $userId) {
            $job = $line->jobCard;

            $this->stock->post(
                $line->part_id, $job->branch_id, 'RETURN_IN',
                (float) $line->qty, (float) $line->unit_cost,
                JobCard::class, $job->id, "Returned from {$job->job_number}", $userId,
            );

            $cost = round((float) $line->qty * (float) $line->unit_cost, 2);
            if (! $line->is_warranty && $cost > 0) {
                $this->gl->post(
                    journalType: 'adjustment',
                    date: now(),
                    description: "Parts returned from {$job->job_number}",
                    lines: [
                        ['account' => Books::STOCK, 'debit' => $cost, 'credit' => 0, 'description' => 'Stock returned from job'],
                        ['account' => Books::COST_OF_SALES, 'debit' => 0, 'credit' => $cost, 'description' => 'Job parts cost reversal'],
                    ],
                    reference: $job->job_number,
                    sourceType: JobCardPart::class,
                    sourceId: $line->id,
                    branch: $job->branch_id,
                    userId: $userId,
                    fromSubLedger: true,
                );
            }

            $line->update(['status' => 'returned']);

            return $line->fresh();
        });
    }
}
