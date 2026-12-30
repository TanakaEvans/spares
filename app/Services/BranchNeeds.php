<?php

namespace App\Services;

use App\Models\StockLevel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What is running low, counting what is already on its way (1.13). */
class BranchNeeds
{
    /**
     * Pieces on their way: moves not yet received, and supplier orders not yet received. What was bought for one
     * customer or one job is spoken for.
     *
     * @return array<string, float> "branch|part" => pieces
     */
    public function coming(int|array|null $branch): array
    {
        $at = (array) $branch;
        $moves = DB::table('stock_transfer_lines as l')->join('stock_transfers as t', 't.id', '=', 'l.transfer_id')->whereIn('t.status', ['draft', 'dispatched'])
            ->when($at, fn ($q) => $q->whereIn('t.to_branch_id', $at))->groupBy('t.to_branch_id', 'l.part_id')->selectRaw('t.to_branch_id as b, l.part_id as p, SUM(l.qty) as n')->get();
        $orders = DB::table('purchase_order_lines as l')->join('purchase_orders as o', 'o.id', '=', 'l.po_id')->whereIn('o.status', ['draft', 'submitted', 'confirmed', 'partial'])
            ->whereNull('l.customer_line_id')->whereNull('l.job_part_id')->whereColumn('l.qty_received', '<', 'l.qty_ordered')
            ->when($at, fn ($q) => $q->whereIn('o.branch_id', $at))->groupBy('o.branch_id', 'l.part_id')->selectRaw('o.branch_id as b, l.part_id as p, SUM((l.qty_ordered - l.qty_received) * COALESCE(l.buy_factor, 1)) as n')->get();
        $coming = [];
        foreach ([$moves, $orders] as $rows) {
            foreach ($rows as $r) {
                $coming["{$r->b}|{$r->p}"] = ($coming["{$r->b}|{$r->p}"] ?? 0) + (float) $r->n;
            }
        }

        return $coming;
    }

    /** How many to get, for a shelf that has this much. */
    public static function wanted(float $have, float $lowest, float $order): float
    {
        return $have > $lowest ? 0.0 : ceil($order > 0 ? $order : max($lowest * 2 - $have, 1));
    }

    /**
     * @param  list<int>  $branches
     * @return Collection<int, array{branch:int,part:int,have:float,coming:float,lowest:float,wanted:float}>
     */
    public function of(array $branches): Collection
    {
        $coming = $this->coming($branches);

        return StockLevel::whereIn('branch_id', $branches)->where('reorder_point', '>', 0)->whereRaw('(qty_on_hand - qty_reserved) <= reorder_point')->whereHas('part', fn ($q) => $q->active())->get()
            ->map(function (StockLevel $l) use ($coming) {
                $shelf = (float) $l->qty_on_hand - (float) $l->qty_reserved;
                $way = $coming["{$l->branch_id}|{$l->part_id}"] ?? 0.0;

                return ['branch' => $l->branch_id, 'part' => $l->part_id, 'have' => $shelf, 'coming' => $way, 'lowest' => (float) $l->reorder_point, 'wanted' => self::wanted($shelf + $way, (float) $l->reorder_point, (float) $l->reorder_qty)];
            })->filter(fn ($r) => $r['wanted'] > 0)->values();
    }
}
