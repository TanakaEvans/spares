<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\Branch;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Parts for jobs (docs/product/06-workshop-pro.md §6.7): asked for → handed over;
 * not on the shelf → ordered, sent by another branch, or bought nearby.
 * Taking from stock itself stays in JobCardService.
 */
class JobPartsService
{
    /** Where the money for a part bought nearby comes from => how the payment is called. */
    public const PAID_FROM = ['till' => 'cash', 'bank' => 'eft', 'later' => null];

    public function __construct(
        private readonly JobCardService $jobs,
        private readonly StockLedgerService $stock,
        private readonly NumberSequenceService $sequences,
        private readonly FeatureService $features,
        private readonly SettingsService $settings,
        private readonly AuditLogService $audit,
    ) {}

    /** Does a storeman hand out the parts here? Off: whoever adds a part takes it at once. */
    public function storeroom(int $branchId): bool
    {
        return $this->features->enabled('workshop.storeroom_issues', $branchId);
    }

    /**
     * Add a part to the job. With a storeman it is asked for and kept aside; without one it is taken now.
     *
     * @return array{0: JobCardPart, 1: ?string} the line, and why it is still waiting
     */
    public function ask(JobCard $job, array $data, ?int $userId): array
    {
        $this->assertOpen($job);
        $line = new JobCardPart(array_intersect_key($data, array_flip(['part_id', 'qty', 'unit_price', 'is_warranty', 'amount_excl', 'amount_vat'])));
        $estimate = array_key_exists('estimate_id', $data) ? $data['estimate_id'] : app(EstimateService::class)->placeFor($job, [$line], [], (bool) ($data['ask'] ?? false))?->id;
        if ($estimate) { // the customer must say yes first: the shelf is not touched
            return [$this->jobs->requestPart($job, ['estimate_id' => $estimate, 'asked_by' => $userId] + $data), null];
        }
        if (! $this->storeroom($job->branch_id) && $job->status !== 'booked') {
            return $this->jobs->addPart($job, $data + ['asked_by' => $userId], $userId);
        }

        return DB::transaction(function () use ($job, $data, $userId) {
            $line = $this->jobs->requestPart($job, $data + ['asked_by' => $userId]);
            $this->keep($line, (float) $line->qty);

            return [$line->fresh(), null];
        });
    }

    /** Something that is on no list, asked for by the mechanic: it waits until somebody buys it. */
    public function askUnlisted(JobCard $job, string $description, float $qty, ?int $userId): JobCardPart
    {
        $this->assertOpen($job);

        return $job->allParts()->create(['part_id' => null, 'description' => $description, 'qty' => $qty, 'unit_price' => 0, 'status' => 'requested', 'approved' => true, 'asked_by' => $userId]);
    }

    /** The customer brings the part: on the job card, never in our stock and never charged. */
    public function brought(JobCard $job, string $description, float $qty, ?int $userId): JobCardPart
    {
        $this->assertOpen($job);

        return $job->parts()->create(['part_id' => null, 'description' => $description, 'qty' => $qty, 'unit_price' => 0, 'status' => 'brought', 'asked_by' => $userId]);
    }

    /** Not on the shelf: put it on *What to order*, for this job. */
    public function order(JobCardPart $line): void
    {
        DB::transaction(function () use ($line) {
            $line = $this->open($line);
            if (! $line->part_id) {
                throw new WorkshopException('This part is not on our list. Write down where you bought it.', 'part');
            }
            $this->keep($line, (float) $line->qty - (float) $line->qty_kept); // what is here now is ours
            if ((float) $line->qty_kept >= (float) $line->qty) {
                throw new WorkshopException('It is on the shelf now. Hand it over.', 'part');
            }
            $line->update(['status' => 'wanted', 'wanted_at' => $line->wanted_at ?? now(), 'transfer_id' => null]);
            $this->waitForParts($line->jobCard);
        });
    }

    /** Ask another branch that has it to send it here. */
    public function askBranch(JobCardPart $line, Branch $from, ?int $userId): StockTransfer
    {
        return DB::transaction(function () use ($line, $from, $userId) {
            $line = $this->open($line);
            if ($this->onItsWay($line->id) > 0 || $this->transferOnItsWay($line)) {
                throw new WorkshopException('This part is already on its way.', 'part');
            }
            $job = $line->jobCard;
            $need = round((float) $line->qty - (float) $line->qty_kept, 2);
            $there = (float) (StockLevel::where('part_id', $line->part_id)->where('branch_id', $from->id)->first()?->qty_available ?? 0);
            if ($need <= 0 || $there < $need) {
                throw new WorkshopException("{$from->name} does not have enough of it any more.", 'part');
            }
            $transfer = app(StockMovementService::class)->createTransfer($from->id, $job->branch_id, [['part_id' => $line->part_id, 'qty' => $need]], "For job {$job->job_number}", $userId);
            $line->update(['status' => 'wanted', 'wanted_at' => $line->wanted_at ?? now(), 'transfer_id' => $transfer->id]);
            $this->waitForParts($job);
            User::active()->where('is_support', false)->get()
                ->filter(fn (User $u) => $u->hasRouteAccess('inventory.transfers.dispatch') && app(BranchContext::class)->reaches($u, $from->id))
                ->each(fn (User $u) => $this->tell($u, 'Another branch needs a part', "{$line->part->part_number} for job {$job->job_number}. Press Send when it leaves.", route('inventory.transfers.index', absolute: false)));

            return $transfer;
        });
    }

    /** The part is not needed any more: what was kept aside goes back on sale. */
    public function notNeeded(JobCardPart $line, ?int $userId): void
    {
        DB::transaction(function () use ($line, $userId) {
            $line = $this->open($line);
            $before = $line->status;
            $this->letGo($line);
            $line->update(['status' => 'not_needed']);
            $this->audit->record('workshop.part_not_needed', $line, ['status' => $before], ['status' => 'not_needed'], $line->description, $userId, $line->jobCard->branch_id);
        });
    }

    /** A job that stops lets go of everything that was kept for it. */
    public function release(JobCard $job): void
    {
        foreach ($job->parts()->whereIn('status', JobCardPart::WAITING)->get() as $line) {
            $this->letGo($line);
            $line->update(['status' => 'not_needed']);
        }
    }

    /**
     * Bought at a shop nearby for this job: supplier order, goods in, the supplier's
     * invoice, the payment and the hand-over in one go. A part that is on no list
     * gets one line on the list, so a workshop without a parts list can work.
     *
     * @param  array{line_id?:?int,part_id?:?int,description?:?string,qty:float,supplier_id?:?int,supplier?:?string,total:float,with_vat:bool,slip?:?string,paid_from:string,unit_price?:?float}  $data  `total` is what the slip says for all of them
     */
    public function bought(JobCard $job, array $data, User $by): JobCardPart
    {
        $this->assertOpen($job);
        $rules = app(BusinessRules::class);
        $pricing = app(PricingService::class);
        $total = round((float) $data['total'], 2);
        $rate = $data['with_vat'] ? $pricing->vatRate() : 0.0;
        $excl = round($total / (1 + $rate / 100), 2);
        if ($rules->over('supplier_order', $total, $job->branch_id) && ! $rules->passes($by, 'supplier_order', $total, $job->branch_id)) {
            throw new WorkshopException('This is more than you may buy without approval. Ask the owner or the manager to enter it.', 'total');
        }

        return DB::transaction(function () use ($job, $data, $by, $total, $excl) {
            $line = empty($data['line_id']) ? null : $this->open($job->parts()->findOrFail($data['line_id']));
            $qty = round((float) $data['qty'], 2);
            if ($line && $qty < round((float) $line->qty - (float) $line->qty_kept, 2)) {
                throw new WorkshopException('The job needs more than this. Buy all of it, or change the job first.', 'qty');
            }
            $part = $line?->part ?? (empty($data['part_id']) ? $this->newPart((string) (($data['description'] ?? null) ?: $line?->description)) : Part::findOrFail($data['part_id']));
            $unit = round($excl / $qty, 4);
            $price = ($data['unit_price'] ?? null) !== null ? (float) $data['unit_price'] : app(PricingService::class)->fromCost($part, $unit, $job->customer, $job->branch_id)['price']
                    ?? round($unit * (1 + (float) $this->settings->get('sales.default_markup_pct', $job->branch_id) / 100), 2);
            if ($line && ! $line->part_id) {
                $line->update(['part_id' => $part->id]); // on the estimate it was only a name
            }
            if (! $line && app(EstimateService::class)->placeFor($job, [new JobCardPart(['part_id' => $part->id, 'qty' => $qty, 'unit_price' => $price])], [])) {
                throw new WorkshopException('The customer has not agreed to this part yet. Put it on the estimate first.', 'total');
            }
            $line ??= $this->jobs->requestPart($job, ['part_id' => $part->id, 'description' => ($data['description'] ?? null) ?: null, 'qty' => $qty, 'unit_price' => $price, 'asked_by' => $by->id]);

            $supplier = $this->supplier($data['supplier_id'] ?? null, trim((string) ($data['supplier'] ?? '')));
            $slip = trim((string) ($data['slip'] ?? '')) ?: $job->job_number;
            $order = PurchaseOrder::create([
                'po_number' => $this->sequences->next('purchase_order', $job->branch_id), 'supplier_id' => $supplier->id, 'branch_id' => $job->branch_id, 'buyer_id' => $by->id,
                'status' => 'submitted', 'order_date' => now()->toDateString(), 'supplier_ref' => $slip, 'notes' => "Bought for job {$job->job_number}", 'subtotal' => $excl, 'total' => $excl,
            ]);
            $bought = $order->lines()->create(['part_id' => $part->id, 'description' => $line->description, 'qty_ordered' => $qty, 'unit_cost' => $unit, 'line_total' => $excl, 'buy_factor' => 1, 'job_part_id' => $line->id]);
            $goods = app(GrnPostingService::class)->receive($order, [['po_line_id' => $bought->id, 'qty_received' => $qty]], $slip, $by->id, notes: "Bought for job {$job->job_number}");
            $invoice = app(SupplierInvoiceService::class)->capture($goods, $slip, now()->toDateString(), $excl, round($total - $excl, 2), $by->id);
            if ($method = self::PAID_FROM[$data['paid_from']]) {
                if ($method === 'cash') {
                    $places = app(CashPlaces::class);
                    $places->assertEnough($places->till(), $job->branch_id, $total);
                }
                app(ApPaymentService::class)->postPayment($supplier, $job->branch_id, $method, (float) $invoice->total, [['supplier_invoice_id' => $invoice->id, 'amount' => (float) $invoice->total]], $slip, null, $by->id);
            }

            if ($job->status === 'booked') { // the car comes later: keep it for that day
                $line = $line->fresh();
                $this->keepAside($line);
                $line->update(['status' => 'arrived', 'arrived_at' => now()]);

                return $line;
            }

            return $this->jobs->issuePart($line->fresh(), $by->id);
        });
    }

    // ── What is still to be bought, and what comes in ────────────────────

    /** Lines for *What to order*. */
    public function toOrder(int|array|null $branchId = null): Collection
    {
        return JobCardPart::where('status', 'wanted')->whereHas('jobCard', fn ($q) => $q->when($branchId, fn ($x) => $x->whereIn('branch_id', (array) $branchId)))
            ->with('jobCard:id,job_number,branch_id,status,drop_off_at,promised_at,vehicle_id', 'jobCard.branch:id,name', 'jobCard.vehicle:id,registration', 'part:id,part_number,description', 'transfer:id,status')->orderBy('wanted_at')->get()
            ->reject(fn (JobCardPart $l) => $this->transferOnItsWay($l))
            ->each(fn (JobCardPart $l) => $l->setAttribute('still_to_buy', round((float) $l->qty - (float) $l->qty_kept - $this->onItsWay($l->id), 2)))
            ->filter(fn (JobCardPart $l) => $l->still_to_buy > 0)->values();
    }

    /** Already on a supplier order for this job, in selling units. */
    public function onItsWay(int $lineId): float
    {
        return round((float) PurchaseOrderLine::where('job_part_id', $lineId)
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['draft', 'submitted', 'confirmed', 'partial']))
            ->get()->sum(fn ($l) => max(0, (float) $l->qty_ordered - (float) $l->qty_received) * (float) $l->buy_factor), 2);
    }

    /** Goods came in on a supplier line that was ordered for a job: keep them aside. Inside the receiving transaction. */
    public function arrived(PurchaseOrderLine $bought, float $qty): void
    {
        $line = $bought->job_part_id ? JobCardPart::whereKey($bought->job_part_id)->lockForUpdate()->first() : null;
        if ($line && $line->part_id === $bought->part_id && $line->jobCard->branch_id === $bought->purchaseOrder->branch_id) {
            $this->cameIn($line, $qty);
        }
    }

    /** The other branch's parts are here. Inside the receiving transaction. */
    public function transferArrived(StockTransfer $transfer): void
    {
        foreach (JobCardPart::where('transfer_id', $transfer->id)->lockForUpdate()->get() as $line) {
            $this->cameIn($line, (float) $transfer->lines->where('part_id', $line->part_id)->sum('qty'));
        }
    }

    private function cameIn(JobCardPart $line, float $qty): void
    {
        if (! in_array($line->status, JobCardPart::WAITING, true)) {
            return; // handed over or cancelled meanwhile: the goods are ordinary stock
        }
        $this->keep($line, min($qty, (float) $line->qty - (float) $line->qty_kept));
        if ($line->status !== 'wanted' || (float) $line->qty_kept < (float) $line->qty) {
            return;
        }
        $line->update(['status' => 'arrived', 'arrived_at' => now()]);
        $job = $line->jobCard;
        User::whereIn('id', array_filter([$line->asked_by, $job->opened_by]))->get()
            ->each(fn (User $u) => $this->tell($u, 'A part for a job is here', "{$line->part->part_number} for job {$job->job_number}".($job->vehicle ? " ({$job->vehicle->registration})" : '').' is kept aside.', route('workshop.jobs.show', $job, false)));
    }

    /** Everything waiting for the storeroom, the job promised first at the top. */
    public function queue(int|array|null $branchId = null): Collection
    {
        return JobCardPart::whereIn('status', JobCardPart::WAITING)
            ->whereHas('jobCard', fn ($q) => $q->when($branchId, fn ($x) => $x->whereIn('branch_id', (array) $branchId)))
            ->with('jobCard.vehicle:id,registration', 'jobCard.technician:id,name', 'jobCard.branch:id,name', 'part:id,part_number,description,barcode_ean,barcode_code128', 'askedBy:id,name', 'transfer:id,transfer_number,status,from_branch_id', 'transfer.fromBranch:id,name')
            ->get()->reject(fn (JobCardPart $l) => $l->jobCard->status === 'booked' && (float) $l->qty_kept >= (float) $l->qty) // kept aside, and the car is not here yet
            ->sortBy(fn (JobCardPart $l) => [$l->jobCard->neededBy()?->timestamp ?? PHP_INT_MAX, $l->created_at->timestamp, $l->id])->values();
    }

    // ── Small steps ──────────────────────────────────────────────────────

    private function open(JobCardPart $line): JobCardPart
    {
        $line = JobCardPart::whereKey($line->id)->lockForUpdate()->firstOrFail();
        if (! in_array($line->status, JobCardPart::WAITING, true)) {
            throw new WorkshopException('This part is not waiting any more.', 'part');
        }

        return $line;
    }

    private function assertOpen(JobCard $job): void
    {
        if (in_array($job->status, ['completed', ...JobCard::OVER], true)) {
            throw new WorkshopException('This job is finished. Nothing can be added to it.', 'part');
        }
    }

    /** Keep aside what is free on the shelf, up to this many. */
    private function keep(JobCardPart $line, float $qty): void
    {
        $free = (float) (StockLevel::where('part_id', $line->part_id)->where('branch_id', $line->jobCard->branch_id)->lockForUpdate()->first()?->qty_available ?? 0);
        $take = round(min($qty, max(0, $free)), 2);
        if ($take > 0) {
            $this->stock->reserve($line->part_id, $line->jobCard->branch_id, $take);
            $line->update(['qty_kept' => round((float) $line->qty_kept + $take, 2)]);
        }
    }

    /** The customer said yes: the shelf keeps it for this job. */
    public function keepAside(JobCardPart $line): void
    {
        $this->keep($line, round((float) $line->qty - (float) $line->qty_kept, 2));
    }

    public function letGo(JobCardPart $line): void
    {
        if ((float) $line->qty_kept > 0) {
            $this->stock->releaseReservation($line->part_id, $line->jobCard->branch_id, (float) $line->qty_kept);
            $line->update(['qty_kept' => 0]);
        }
    }

    private function transferOnItsWay(JobCardPart $line): bool
    {
        return $line->transfer_id !== null && in_array($line->transfer?->status, ['draft', 'dispatched'], true);
    }

    private function waitForParts(JobCard $job): void
    {
        if ($job->canTransitionTo('awaiting_parts')) {
            $job->update(['status' => 'awaiting_parts']);
        }
    }

    /** A part we do not sell, bought once: the same words find the same part again. */
    private function newPart(string $description): Part
    {
        $description = trim($description);
        if ($description === '') {
            throw new WorkshopException('Say what you bought.', 'description');
        }

        return Part::where('description', $description)->where('is_active', true)->first() ?? Part::create([
            'part_number' => $this->sequences->next('job_part'), 'description' => $description, 'is_active' => true,
            'category_id' => PartCategory::firstOrCreate(['code' => 'MISC'], ['name' => 'Unclassified', 'sort_order' => 100, 'is_active' => true])->id,
            'unit_id' => (UnitOfMeasure::where('abbreviation', 'ea')->first() ?? UnitOfMeasure::first() ?? UnitOfMeasure::create(['name' => 'Each', 'abbreviation' => 'ea']))->id,
        ]);
    }

    private function supplier(?int $id, string $name): Supplier
    {
        if (! $id && $name === '') {
            throw new WorkshopException('Say where you bought it.', 'supplier');
        }

        return $id ? Supplier::findOrFail($id) : (Supplier::where('name', $name)->first() ?? Supplier::create([
            'supplier_number' => $this->sequences->next('supplier'), 'name' => $name, 'type' => 'local', 'payment_terms_days' => 0, 'is_active' => true, 'notes' => 'Added when a part was bought for a job.',
        ]));
    }

    private function tell(User $user, string $title, string $message, string $url): void
    {
        $user->notify(new SystemAlert('workshop.parts', ['label' => 'Parts for jobs', 'severity' => 'info'], compact('title', 'message', 'url')));
    }
}
