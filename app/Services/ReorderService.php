<?php

namespace App\Services;

use App\Models\ApprovedSupplier;
use App\Models\PartUnit;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\SupplierPriceListItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reorder management (Module 1.5): what is below its reorder point,
 * and one-click draft POs to each part's preferred supplier.
 */
class ReorderService
{
    public function __construct(private readonly NumberSequenceService $sequences, private readonly PlaceOrder $placing)
    {
    }

    /** Parts at/below reorder point: available (on hand − reserved) ≤ reorder_point. */
    public function belowReorder(int|array|null $branchId = null): Collection
    {
        $asked = app(LostSalesService::class)->outOfStock($branchId);
        $coming = app(BranchNeeds::class)->coming($branchId);
        $staff = app(RequisitionService::class)->asked($branchId); // on this screen too, as its own line
        $rows = StockLevel::with(['part:id,part_number,description', 'branch:id,name'])
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->where('reorder_point', '>', 0)
            ->whereRaw('(qty_on_hand - qty_reserved) <= reorder_point')
            ->get()
            ->map(function (StockLevel $level) use ($asked, $coming, $staff) {
                $preferred = ApprovedSupplier::with('supplier:id,name')
                    ->where('part_id', $level->part_id)
                    ->orderByDesc('is_preferred')
                    ->first();

                $available = (float) $level->qty_on_hand - (float) $level->qty_reserved;
                $way = $coming[$level->branch_id.'|'.$level->part_id] ?? 0.0; // ordered or sent already
                $wanted = $staff[$level->branch_id.'|'.$level->part_id] ?? 0.0;
                $suggested = (float) $level->reorder_qty > 0
                    ? (float) $level->reorder_qty
                    : max((float) $level->reorder_point * 2 - $available - $way - $wanted, 1);
                $missed = $asked[$level->branch_id.'|'.$level->part_id] ?? 0; // customers we had to send away
                $suggested += $missed;

                return [
                    'stock_level_id' => $level->id,
                    'part_id' => $level->part_id,
                    'part_number' => $level->part->part_number,
                    'description' => $level->part->description,
                    'branch_id' => $level->branch_id,
                    'branch' => $level->branch->name,
                    'available' => $available,
                    'reorder_point' => (float) $level->reorder_point,
                    'suggested_qty' => round($suggested, 2),
                    'missed' => $missed,
                    'coming' => $way,
                    'staff_asked' => $wanted,
                    'enough' => $available + $way + $wanted > (float) $level->reorder_point, // when what is on its way is here
                    'preferred_supplier_id' => $preferred?->supplier_id,
                    'preferred_supplier' => $preferred?->supplier?->name,
                ];
            });

        $units = self::buyingUnits($rows->pluck('part_id')->all());

        return $rows->map(fn (array $r) => $r + ['needs_cost' => $this->needsCost($r['part_id'], $r['preferred_supplier_id'], $r['branch_id']), 'buy_unit' => $units->get($r['part_id'])?->unit->name, 'buy_factor' => (float) ($units->get($r['part_id'])?->factor ?? 1)])->values();
    }

    /** Lines customers have ordered and are waiting for, in the same shape as belowReorder(). */
    public function forCustomers(int|array|null $branchId = null): Collection
    {
        $lines = app(SpecialOrderService::class)->toOrder($branchId);
        $units = self::buyingUnits($lines->pluck('part_id')->all());
        $preferred = ApprovedSupplier::with('supplier:id,name')->whereIn('part_id', $lines->pluck('part_id'))->orderBy('is_preferred')->get()->keyBy('part_id');

        return $lines->map(fn ($l) => [
            'customer_line_id' => $l->id, 'part_id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->part?->description,
            'branch_id' => $l->document->branch_id, 'branch' => $l->document->branch?->name, 'suggested_qty' => $l->still_to_buy,
            'order_id' => $l->document_id, 'order_number' => $l->document->document_number, 'customer_id' => $l->document->customer_id, 'customer' => $l->document->customer?->name,
            'preferred_supplier_id' => $preferred->get($l->part_id)?->supplier_id, 'preferred_supplier' => $preferred->get($l->part_id)?->supplier?->name,
            'needs_cost' => $this->needsCost($l->part_id, $preferred->get($l->part_id)?->supplier_id, $l->document->branch_id),
            'buy_unit' => $units->get($l->part_id)?->unit->name, 'buy_factor' => (float) ($units->get($l->part_id)?->factor ?? 1),
        ])->values();
    }

    /** Parts that jobs are waiting for, in the same shape as belowReorder(). */
    public function forJobs(int|array|null $branchId = null): Collection
    {
        if (! app(FeatureService::class)->enabled('workshop', $branchId)) {
            return collect();
        }
        $lines = app(JobPartsService::class)->toOrder($branchId);
        $units = self::buyingUnits($lines->pluck('part_id')->all());
        $preferred = ApprovedSupplier::with('supplier:id,name')->whereIn('part_id', $lines->pluck('part_id'))->orderBy('is_preferred')->get()->keyBy('part_id');

        return $lines->map(fn ($l) => [
            'job_part_id' => $l->id, 'part_id' => $l->part_id, 'part_number' => $l->part->part_number, 'description' => $l->part->description,
            'branch_id' => $l->jobCard->branch_id, 'branch' => $l->jobCard->branch?->name, 'suggested_qty' => $l->still_to_buy,
            'job_id' => $l->job_card_id, 'job_number' => $l->jobCard->job_number, 'car' => $l->jobCard->vehicle?->registration, 'car_id' => $l->jobCard->vehicle_id, 'promised_at' => $l->jobCard->neededBy()?->toDateString(),
            'preferred_supplier_id' => $preferred->get($l->part_id)?->supplier_id, 'preferred_supplier' => $preferred->get($l->part_id)?->supplier?->name,
            'needs_cost' => $this->needsCost($l->part_id, $preferred->get($l->part_id)?->supplier_id, $l->jobCard->branch_id),
            'buy_unit' => $units->get($l->part_id)?->unit->name, 'buy_factor' => (float) ($units->get($l->part_id)?->factor ?? 1),
        ])->values();
    }

    /** Approved requisitions of staff, in the same shape as belowReorder(). */
    public function forRequests(int|array|null $branchId = null): Collection
    {
        $lines = app(RequisitionService::class)->toOrder($branchId);
        $units = self::buyingUnits($lines->pluck('part_id')->all());
        $preferred = ApprovedSupplier::with('supplier:id,name')->whereIn('part_id', $lines->pluck('part_id'))->orderBy('is_preferred')->get()->keyBy('part_id');

        return $lines->map(function ($l) use ($units, $preferred) {
            $r = $l->requisition;
            $supplier = $preferred->get($l->part_id);

            return [
                'requisition_line_id' => $l->id, 'part_id' => $l->part_id, 'part_number' => $l->part->part_number, 'description' => $l->part->description, 'in_use' => $l->part->is_active,
                'branch_id' => $r->branch_id, 'branch' => $r->branch?->name, 'suggested_qty' => $l->toOrder(),
                'requisition_id' => $r->id, 'requisition' => $r->number, 'by' => $r->requestedBy?->name, 'by_id' => $r->requested_by, 'urgent' => $r->urgent, 'needed_by' => $r->needed_by?->toDateString(), 'purpose' => $r->purpose,
                'preferred_supplier_id' => $supplier?->supplier_id, 'preferred_supplier' => $supplier?->supplier?->name,
                'needs_cost' => $this->bestCost($l->part_id, (int) $supplier?->supplier_id, $r->branch_id) <= 0,
                'buy_unit' => $units->get($l->part_id)?->unit->name, 'buy_factor' => (float) ($units->get($l->part_id)?->factor ?? 1),
            ];
        })->values();
    }

    /** We never bought it and have no price of this supplier: the buyer must say what it costs, or it would come into stock for nothing. */
    public function needsCost(int $partId, ?int $supplierId, int $branchId): bool
    {
        return $supplierId !== null && $this->bestCost($partId, $supplierId, $branchId) <= 0;
    }

    /** @return Collection<int, PartUnit> how each of these parts is usually bought, by part */
    public static function buyingUnits(array $partIds): Collection
    {
        return app(FeatureService::class)->enabled('stock.bulk_units')
            ? PartUnit::with('unit')->whereIn('part_id', $partIds)->where('is_buying_default', true)->get()->keyBy('part_id')
            : collect();
    }

    /**
     * Make and place one order for each supplier. An order above the owner's rule stays a draft and waits for approval.
     * Cost: active supplier price list → fallback current AVCO.
     *
     * @param  array  $rows  [['part_id'=>, 'qty'=>, 'supplier_id'=>, 'cost'=> for one as the supplier sells it, only when we know none], …]
     * @return Collection<PurchaseOrder>
     */
    public function createOrders(int $branchId, array $rows, ?int $userId = null): Collection
    {
        $bySupplier = collect($rows)->groupBy('supplier_id');

        if ($bySupplier->has('') || $bySupplier->has(null)) {
            throw new InvalidArgumentException('Every line needs a supplier — set an approved supplier for parts without one.');
        }

        $units = self::buyingUnits(collect($rows)->pluck('part_id')->all());

        $by = $userId ? User::find($userId) : null;
        $days = Supplier::whereIn('id', $bySupplier->keys())->pluck('lead_time_days', 'id');

        $requisitions = app(RequisitionService::class)->idsBehind($rows);

        return DB::transaction(function () use ($bySupplier, $branchId, $userId, $units, $by, $days, $requisitions) {
            app(RequisitionService::class)->assertMayOrder($bySupplier->flatten(1), $branchId, $requisitions);

            return $bySupplier->map(function (Collection $lines, $supplierId) use ($branchId, $userId, $units, $by, $days) {
                $po = PurchaseOrder::create([
                    'po_number' => $this->sequences->next('purchase_order', $branchId),
                    'supplier_id' => (int) $supplierId,
                    'branch_id' => $branchId,
                    'buyer_id' => $userId,
                    'status' => 'draft',
                    'order_date' => now()->toDateString(),
                    'expected_date' => isset($days[$supplierId]) ? now()->addDays((int) $days[$supplierId])->toDateString() : null,
                    'notes' => 'Made from What to order',
                ]);

                $subtotal = 0.0;

                foreach ($lines as $line) {
                    // What we need is in selling units; the supplier sells whole drums and boxes.
                    $unit = $units->get((int) $line['part_id']);
                    $factor = $unit ? (float) $unit->factor : 1.0;
                    $cost = round($this->bestCost((int) $line['part_id'], (int) $supplierId, $branchId) * $factor, 4);
                    if ($cost <= 0) {
                        $cost = round((float) ($line['cost'] ?? 0), 4);
                    }
                    $qty = $unit ? ceil(round((float) $line['qty'] / $factor, 4)) : (float) $line['qty'];
                    $part = \App\Models\Part::findOrFail($line['part_id']);
                    if ($cost <= 0) {
                        throw new InvalidArgumentException("Fill in what {$part->part_number} costs. Without a price it would come into stock for nothing.");
                    }

                    $po->lines()->create([
                        'part_id' => $part->id,
                        'description' => $part->description,
                        'qty_ordered' => $qty,
                        'unit_cost' => $cost,
                        'line_total' => round($qty * $cost, 2),
                        'buy_unit' => $unit?->unit->name, 'buy_factor' => $factor,
                        'customer_line_id' => $line['customer_line_id'] ?? null, 'job_part_id' => $line['job_part_id'] ?? null, 'requisition_line_id' => $line['requisition_line_id'] ?? null,
                    ]);

                    $subtotal += round($qty * $cost, 2);
                }

                $po->update(['subtotal' => $subtotal, 'total' => $subtotal]);
                $this->placing->place($po, $by);

                return $po->fresh('lines');
            })->values();
        });
    }

    private function bestCost(int $partId, int $supplierId, int $branchId): float
    {
        $priceListCost = SupplierPriceListItem::where('part_id', $partId)
            ->whereHas('priceList', fn ($q) => $q->where('supplier_id', $supplierId)->where('status', 'active'))
            ->value('cost_price');

        if ($priceListCost !== null) {
            return (float) $priceListCost;
        }

        return (float) (StockLevel::where('part_id', $partId)
            ->where('branch_id', $branchId)->value('average_cost') ?? 0);
    }
}
