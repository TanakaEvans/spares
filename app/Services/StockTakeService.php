<?php

namespace App\Services;

use App\Exceptions\AlreadyCountedException;
use App\Models\StockLevel;
use App\Models\StockTake;
use App\Models\StockTakeCount;
use App\Models\StockTakeLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stock takes (Module 1.4): freeze a system snapshot, count, review the
 * variance, then post the difference as one adjustment through
 * StockMovementService — the ledger stays the single source of truth.
 */
class StockTakeService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly StockMovementService $movements,
    ) {
    }

    /**
     * Open a take and snapshot system quantities. For a full take, every part
     * with a stock level at the branch is included; a spot take snapshots only
     * the given parts.
     *
     * @param  int[]  $partIds  spot takes only
     */
    public function start(int $branchId, string $type = 'full', array $partIds = [], ?int $userId = null): StockTake
    {
        if (! in_array($type, ['full', 'spot'], true)) {
            throw new InvalidArgumentException('Stock count type must be full or spot.');
        }
        if ($type === 'spot' && $partIds === []) {
            throw new InvalidArgumentException('A spot take needs at least one part.');
        }

        return DB::transaction(function () use ($branchId, $type, $partIds, $userId) {
            $take = StockTake::create([
                'take_number' => $this->sequences->next('stock_take', $branchId),
                'branch_id' => $branchId,
                'type' => $type,
                'status' => 'counting',
                'started_by' => $userId,
            ]);

            $levels = StockLevel::where('branch_id', $branchId)
                ->when($type === 'spot', fn ($q) => $q->whereIn('part_id', $partIds))
                ->get();

            foreach ($levels as $level) {
                $take->lines()->create([
                    'part_id' => $level->part_id,
                    'system_qty' => (float) $level->qty_on_hand,
                    'unit_cost' => (float) $level->average_cost,
                ]);
            }

            return $take->fresh('lines');
        });
    }

    /**
     * A number typed on the PC: for the part as a whole, in place of everything counted before.
     * It may have been written on paper hours ago, so what should be there stays as it was read.
     */
    public function recordCount(StockTakeLine $line, float $countedQty, ?int $userId = null): StockTakeLine
    {
        return DB::transaction(function () use ($line, $countedQty, $userId) {
            $take = $this->counting($line->take);
            $this->notBelowNothing($countedQty);
            $line->counts()->delete();
            $line->counts()->create(['qty' => $countedQty, 'on_hand' => $line->system_qty, 'user_id' => $userId]);

            return $this->addUp($line);
        });
    }

    /**
     * One person counted one part on one shelf (docs/modules/01-inventory-management/1.12).
     *
     * @param  string  $how  new: nobody counted it here; add: beside what others counted; replace: mine is right
     * @param  int|null  $after  the last count of others this person saw before choosing add or replace
     * @param  string|null  $key  the same count sent twice is saved once
     *
     * @throws AlreadyCountedException
     */
    public function count(StockTake $take, int $partId, ?string $shelf, float $qty, User $by, string $how = 'new', ?int $after = null, ?string $key = null): StockTakeLine
    {
        return DB::transaction(function () use ($take, $partId, $shelf, $qty, $by, $how, $after, $key) {
            $take = $this->counting($take);
            if ($key && $done = StockTakeCount::where('key', $key)->first()) {
                return $done->line;
            }
            $this->notBelowNothing($qty);
            $line = $take->lines()->firstOrCreate(['part_id' => $partId], ['system_qty' => $this->onHand($take, $partId), 'unit_cost' => app(PricingService::class)->costFor($partId, $take->branch_id)]);
            // A count of the whole part and a count of one shelf are about the same goods.
            $same = $line->counts()->with('user:id,name')->orderBy('id')->get()->filter(fn (StockTakeCount $c) => $shelf === null || $c->shelf === null || $c->shelf === $shelf);
            if ($same->isNotEmpty() && ($how === 'new' || $same->max('id') !== $after)) {
                throw new AlreadyCountedException($same->values());
            }
            if ($how === 'replace') {
                $line->counts()->whereIn('id', $same->pluck('id'))->delete();
            }
            $line->counts()->create(['shelf' => $shelf, 'qty' => $qty, 'on_hand' => $this->onHand($take, $partId), 'user_id' => $by->id, 'key' => $key]);

            return $this->addUp($line);
        });
    }

    public function takeBack(StockTakeCount $count): StockTakeLine
    {
        return DB::transaction(function () use ($count) {
            $this->counting($count->line->take);
            $count->delete();

            return $this->addUp($count->line);
        });
    }

    /** What was counted is the sum of the shelves; what should be there is what the system had at the first one. */
    private function addUp(StockTakeLine $line): StockTakeLine
    {
        $counts = $line->counts()->orderBy('id')->get();
        $first = $counts->first();
        $line->update($first === null ? ['counted_qty' => null] : ['counted_qty' => $counts->sum(fn ($c) => (float) $c->qty), 'system_qty' => $first->on_hand, 'system_at' => $first->key ? $first->created_at : $line->system_at]);

        return $line;
    }

    /** The count, held until this is saved: two people never write at the same time. */
    private function counting(StockTake $take): StockTake
    {
        $take = StockTake::lockForUpdate()->findOrFail($take->id);
        if ($take->status !== 'counting') {
            throw new InvalidArgumentException('This count is closed. Nothing can be counted any more.');
        }

        return $take;
    }

    private function notBelowNothing(float $qty): void
    {
        if ($qty < 0) {
            throw new InvalidArgumentException('A count cannot be less than nothing.');
        }
    }

    private function onHand(StockTake $take, int $partId): float
    {
        return (float) StockLevel::where('branch_id', $take->branch_id)->where('part_id', $partId)->value('qty_on_hand');
    }

    public function moveToReview(StockTake $take): StockTake
    {
        if ($take->status !== 'counting') {
            throw new InvalidArgumentException("Take {$take->take_number} is not counting.");
        }

        $take->update(['status' => 'review']);

        return $take;
    }

    /**
     * Post the variance. Uncounted lines are treated as counted at system qty
     * (no change). The net difference becomes a single stock adjustment.
     */
    public function post(StockTake $take, ?int $userId = null): StockTake
    {
        if (! in_array($take->status, ['counting', 'review'], true)) {
            throw new InvalidArgumentException("Take {$take->take_number} is already {$take->status}.");
        }

        return DB::transaction(function () use ($take, $userId) {
            $take = StockTake::lockForUpdate()->with('lines')->findOrFail($take->id);
            if (! in_array($take->status, ['counting', 'review'], true)) {
                throw new InvalidArgumentException("Take {$take->take_number} is already {$take->status}.");
            }
            $adjustmentLines = [];

            foreach ($take->lines as $line) {
                if ($line->counted_qty === null) {
                    continue; // never counted → no variance
                }

                $variance = round((float) $line->counted_qty - (float) $line->system_qty, 2);
                if (abs($variance) < 0.005) {
                    continue;
                }

                $adjustmentLines[] = [
                    'part_id' => $line->part_id,
                    'direction' => $variance > 0 ? 'in' : 'out',
                    'qty' => abs($variance),
                    'unit_cost' => (float) $line->unit_cost,
                ];
            }

            if ($adjustmentLines !== []) {
                $adjustment = $this->movements->postAdjustment(
                    $take->branch_id,
                    'STOCKTAKE',
                    $adjustmentLines,
                    "Stock count {$take->take_number}",
                    $userId,
                );
                $take->adjustment_id = $adjustment->id;
            }

            $take->update([
                'status' => 'posted',
                'adjustment_id' => $take->adjustment_id,
                'posted_at' => now(),
            ]);

            return $take->fresh('lines');
        });
    }
}
