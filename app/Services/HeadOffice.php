<?php

namespace App\Services;

use App\Models\ApprovedSupplier;
use App\Models\Branch;
use App\Models\DeliveryRun;
use App\Models\Part;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Platform\Exceptions\RefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One store supplies the other branches (docs/modules/01-inventory-management/1.13-head-office.md). */
class HeadOffice
{
    public function __construct(private readonly BranchNeeds $needs, private readonly StockMovementService $moves, private readonly ReorderService $orders) {}

    /** @return Collection<int, Branch> branches that supply others */
    public function stores(): Collection
    {
        return Branch::where('status', 'active')->whereIn('id', Branch::where('status', 'active')->whereNotNull('supplied_by_id')->select('supplied_by_id'))->orderBy('name')->get();
    }

    /** @return Collection<int, Branch> */
    public function suppliedBy(Branch|int $store): Collection
    {
        return Branch::where('status', 'active')->where('supplied_by_id', $store instanceof Branch ? $store->id : $store)->orderBy('name')->get();
    }

    /** May this branch get its stock from that one? Never in a circle. */
    public function maySupply(Branch $branch, ?int $store): bool
    {
        for ($at = $store, $steps = 0; $at !== null && $steps < 50; $steps++) {
            if ($at === $branch->id) {
                return false;
            }
            $at = Branch::whereKey($at)->value('supplied_by_id');
        }

        return true;
    }

    /**
     * What each branch needs and what the store can give of it.
     *
     * @return Collection<int, array{branch:int,part:int,have:float,coming:float,lowest:float,wanted:float,give:float}>
     */
    public function share(Branch $store): Collection
    {
        $needs = $this->needs->of($this->suppliedBy($store)->modelKeys());
        $free = $this->free($store->id, $needs->pluck('part')->unique()->all());

        return $needs->groupBy('part')->flatMap(function (Collection $rows, int $part) use ($free) {
            $left = floor(max(0, $free[$part] ?? 0));
            $rows = $rows->sortBy(fn ($r) => ($r['have'] + $r['coming']) / $r['lowest'])->values()->map(fn ($r) => $r + ['give' => 0.0])->all();
            foreach (['lowest', 'wanted'] as $until) { // the emptiest first up to its lowest quantity, then the rest
                foreach ($rows as $i => $r) {
                    $still = $until === 'wanted' ? $r['wanted'] - $r['give'] : min($r['wanted'], max(0, ceil($r['lowest'] - $r['have'] - $r['coming'])));
                    $take = min($left, max(0, $still));
                    $rows[$i]['give'] += $take;
                    $left -= $take;
                }
            }

            return $rows;
        })->values();
    }

    /** On the shelf, not kept for a customer, and not in a move that waits to be sent. @return array<int, float> */
    private function free(int $store, array $parts): array
    {
        $going = StockTransferLine::whereIn('part_id', $parts)->whereHas('transfer', fn ($q) => $q->where('status', 'draft')->where('from_branch_id', $store))->groupBy('part_id')->selectRaw('part_id, SUM(qty) as n')->pluck('n', 'part_id');

        return StockLevel::where('branch_id', $store)->whereIn('part_id', $parts)->get()->mapWithKeys(fn (StockLevel $l) => [$l->part_id => (float) $l->qty_on_hand - (float) $l->qty_reserved - (float) ($going[$l->part_id] ?? 0)])->all();
    }

    /** @param  list<array{branch_id:int,part_id:int,qty:float}>  $lines */
    public function makeRun(Branch $store, array $lines, ?string $driver, ?string $notes, int $by): DeliveryRun
    {
        $lines = collect($lines)->filter(fn ($l) => $l['qty'] > 0);
        if ($lines->isEmpty()) {
            throw new RefusedException('There is nothing to send. Fill in how many.');
        }
        $known = $this->suppliedBy($store)->modelKeys();
        if ($lines->pluck('branch_id')->diff($known)->isNotEmpty()) {
            throw new RefusedException("One of these branches does not get its stock from {$store->name}.");
        }
        $free = $this->free($store->id, $lines->pluck('part_id')->unique()->all());
        foreach ($lines->groupBy('part_id') as $part => $rows) {
            if ($rows->sum('qty') > ($free[$part] ?? 0)) {
                throw new RefusedException(sprintf('%s has only %s of %s to give.', $store->name, (float) max(0, $free[$part] ?? 0), Part::find($part)?->part_number));
            }
        }

        return DB::transaction(function () use ($store, $lines, $driver, $notes, $by) {
            $run = DeliveryRun::create(['branch_id' => $store->id, 'driver' => $driver, 'notes' => $notes, 'created_by' => $by]);
            foreach ($lines->groupBy('branch_id') as $branch => $rows) {
                $this->moves->createTransfer($store->id, (int) $branch, $rows->map(fn ($l) => ['part_id' => $l['part_id'], 'qty' => $l['qty']])->values()->all(), "Delivery {$run->id}", $by)->update(['run_id' => $run->id]);
            }

            return $run;
        });
    }

    /** The picker found fewer. None at all takes the line away. */
    public function change(DeliveryRun $run, StockTransferLine $line, float $qty): void
    {
        $this->mustWait($run);
        if ($line->transfer->run_id !== $run->id) {
            throw new RefusedException('This line is not in this delivery.');
        }
        $more = $qty - (float) $line->qty;
        if ($more > 0 && $more > ($this->free($run->branch_id, [$line->part_id])[$line->part_id] ?? 0)) {
            throw new RefusedException("{$run->branch->name} does not have that many.");
        }
        DB::transaction(function () use ($line, $qty) {
            $qty > 0 ? $line->update(['qty' => $qty]) : $line->delete();
            if ($line->transfer->lines()->doesntExist()) {
                $line->transfer->update(['status' => 'cancelled']);
            }
        });
    }

    public function leave(DeliveryRun $run, int $by): void
    {
        DB::transaction(function () use ($run, $by) {
            $run = DeliveryRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->mustWait($run);
            $moves = $run->moves()->where('status', 'draft')->with('lines')->get();
            if ($moves->isEmpty()) {
                throw new RefusedException('Nothing is left in this delivery. Cancel it.');
            }
            $moves->each(fn (StockTransfer $t) => $this->moves->dispatchTransfer($t, $by));
            $run->update(['status' => 'left', 'left_at' => now()]);
        });
    }

    public function cancel(DeliveryRun $run): void
    {
        DB::transaction(function () use ($run) {
            $run = DeliveryRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->mustWait($run);
            $run->moves()->where('status', 'draft')->update(['status' => 'cancelled']);
            $run->update(['status' => 'cancelled']);
        });
    }

    private function mustWait(DeliveryRun $run): void
    {
        if ($run->status !== 'open') {
            throw new RefusedException($run->status === 'left' ? 'This delivery has left already.' : 'This delivery was cancelled.');
        }
    }

    /**
     * Everything to buy for these branches: once for each part and place of delivery.
     *
     * @param  list<int>  $branches
     * @return Collection<int, array<string, mixed>>
     */
    public function toBuy(array $branches): Collection
    {
        $all = Branch::where('status', 'active')->whereIn('id', $branches)->get()->keyBy('id');
        $buy = []; // "place|part" => who needs how many
        $own = $this->needs->of($all->modelKeys());
        foreach ($own as $n) {
            if ($all[$n['branch']]->supplied_by_id === null) {
                $buy["{$n['branch']}|{$n['part']}"][$n['branch']] = $n['wanted'];
            }
        }
        foreach ($this->stores()->whereIn('id', $branches) as $store) {
            $coming = $this->needs->coming($store->id);
            foreach ($this->share($store)->groupBy('part') as $part => $rows) {
                $short = $rows->mapWithKeys(fn ($r) => [$r['branch'] => $r['wanted'] - $r['give']])->filter(fn ($n) => $n > 0);
                // What the store has ordered already comes for these branches first.
                $way = isset($buy["{$store->id}|{$part}"]) ? 0.0 : ($coming["{$store->id}|{$part}"] ?? 0.0);
                foreach ($short as $branch => $n) {
                    $covered = min($way, $n);
                    $way -= $covered;
                    if ($n > $covered) {
                        $buy["{$store->id}|{$part}"][$branch] = $n - $covered;
                    }
                }
            }
        }
        $ids = collect(array_keys($buy))->map(fn ($k) => (int) explode('|', $k)[1])->unique()->values();
        $parts = Part::whereIn('id', $ids)->get(['id', 'part_number', 'description'])->keyBy('id');
        $from = ApprovedSupplier::with('supplier:id,name')->whereIn('part_id', $ids)->orderBy('is_preferred')->get()->keyBy('part_id');
        $units = ReorderService::buyingUnits($ids->all());

        return collect($buy)->map(function (array $who, string $key) use ($parts, $from, $units, $all) {
            [$place, $part] = array_map(intval(...), explode('|', $key));
            $supplier = $from->get($part)?->supplier_id;

            return ['key' => $key, 'branch_id' => $place, 'branch' => $all[$place]->name, 'part_id' => $part, 'part_number' => $parts[$part]->part_number, 'description' => $parts[$part]->description,
                'for' => collect($who)->map(fn ($n, $b) => ['id' => $b, 'name' => $all[$b]->name ?? Branch::find($b)?->name, 'qty' => $n])->values(), 'qty' => array_sum($who),
                'supplier_id' => $supplier, 'supplier' => $from->get($part)?->supplier?->name, 'needs_cost' => $this->orders->needsCost($part, $supplier, $place),
                'buy_unit' => $units->get($part)?->unit->name, 'buy_factor' => (float) ($units->get($part)?->factor ?? 1)];
        })->sortBy('part_number')->values();
    }

    /** One order for each supplier and place of delivery. */
    public function order(array $rows, int $by): Collection
    {
        return DB::transaction(fn () => collect($rows)->groupBy('branch_id')->flatMap(fn (Collection $lines, int $branch) => $this->orders->createOrders($branch, $lines->all(), $by)));
    }
}
