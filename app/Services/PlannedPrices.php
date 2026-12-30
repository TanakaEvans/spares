<?php

namespace App\Services;

use App\Models\PlannedPrice;
use App\Models\PriceList;
use App\Models\PriceListItem;
use Illuminate\Support\Facades\DB;

/** Prices that start on a later day (docs/modules/01-inventory-management/1.13-head-office.md). */
class PlannedPrices
{
    public function plan(PriceList $list, int $part, float $price, string $day, ?int $by): PlannedPrice
    {
        $plan = PlannedPrice::where('price_list_id', $list->id)->where('part_id', $part)->onDay('from_day', $day)->first() ?? new PlannedPrice(['price_list_id' => $list->id, 'part_id' => $part, 'from_day' => $day]);
        $plan->fill(['price' => $price, 'applied_at' => null, 'created_by' => $by])->save();

        return $plan;
    }

    /** The whole list up or down, from the prices of today. @return int how many */
    public function planAll(PriceList $list, float $percent, string $day, ?int $by): int
    {
        $done = 0;
        $now = now();
        PriceListItem::where('price_list_id', $list->id)->orderBy('id')->chunkById(1000, function ($items) use ($list, $percent, $day, $by, $now, &$done) {
            PlannedPrice::upsert($items->map(fn (PriceListItem $i) => ['price_list_id' => $list->id, 'part_id' => $i->part_id, 'price' => round((float) $i->price * (1 + $percent / 100), 2), 'from_day' => $day, 'applied_at' => null, 'created_by' => $by, 'created_at' => $now, 'updated_at' => $now])->all(),
                ['price_list_id', 'part_id', 'from_day'], ['price', 'applied_at', 'created_by', 'updated_at']);
            $done += $items->count();
        });

        return $done;
    }

    /** Puts in place what is due, the oldest day first. @return int how many */
    public function apply(): int
    {
        $done = 0;
        while (($due = PlannedPrice::whereNull('applied_at')->untilDay('from_day', today()->toDateString())->orderBy('from_day')->orderBy('id')->limit(500)->get())->isNotEmpty()) {
            DB::transaction(function () use ($due, &$done) {
                foreach ($due as $plan) {
                    if (PlannedPrice::whereKey($plan->id)->whereNull('applied_at')->update(['applied_at' => now()]) === 1) {
                        PriceListItem::updateOrCreate(['price_list_id' => $plan->price_list_id, 'part_id' => $plan->part_id], ['price' => $plan->price]);
                        $done++;
                    }
                }
            });
        }

        return $done;
    }
}
