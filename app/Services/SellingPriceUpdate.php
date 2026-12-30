<?php

namespace App\Services;

use App\Models\CustomerGroup;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\SupplierPriceList;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** After new costs: what the typed selling prices should become, and which now earn too little. */
class SellingPriceUpdate
{
    public function __construct(private readonly PriceFileService $files, private readonly PricingService $pricing, private readonly BusinessRules $rules) {}

    /** Without a rule for its group, a list with its own prices keeps the mark-up each part has. */
    public function usualWay(PriceList $prices): string
    {
        return $prices->is_default ? 'rules' : 'same';
    }

    /**
     * Parts of this file with a typed price on that list.
     *
     * @param  string  $way  rules: what our rules or mark-up give; same: the mark-up it has now
     * @return Collection<int, array{part_id:int, item_id:int, old_cost:?float, new_cost:float, price:float, better:?float, low:bool, up:bool}>
     */
    public function rows(SupplierPriceList $file, PriceList $prices, string $way): Collection
    {
        $costs = $this->files->compare($file)->whereNotNull('part_id')->whereNotNull('new')->keyBy('part_id');
        $typed = PriceListItem::where('price_list_id', $prices->id)->whereIn('part_id', $costs->keys())->get(['id', 'part_id', 'price']);
        $group = $prices->is_default ? null : CustomerGroup::where('price_list_id', $prices->id)->value('id');
        $by = $this->pricing->manyFromCost($typed->mapWithKeys(fn ($t) => [$t->part_id => $costs[$t->part_id]['new']])->all(), $group);

        return $typed->map(function (PriceListItem $t) use ($costs, $by, $way) {
            ['old' => $old, 'new' => $new] = $costs[$t->part_id];
            $price = (float) $t->price;
            $better = $way === 'same' ? ($old > 0 ? round($price * $new / $old, 2) : null) : $by[$t->part_id]['price'];

            return ['part_id' => $t->part_id, 'item_id' => $t->id, 'old_cost' => $old, 'new_cost' => $new, 'price' => $price, 'better' => $better,
                'low' => $price < $new - 0.004 || $this->rules->priceTooLow($price, $new, null, $by[$t->part_id]['min_markup']), 'up' => $better !== null && $better > $price + 0.004];
        })->values();
    }

    /**
     * @param  list<int>|null  $parts  null: every part whose price should go up
     * @return int how many changed
     */
    public function save(SupplierPriceList $file, PriceList $prices, string $way, ?array $parts): int
    {
        return DB::transaction(function () use ($file, $prices, $way, $parts) {
            $rows = $this->rows($file, $prices, $way)->filter(fn ($r) => $r['better'] > 0 && abs($r['better'] - $r['price']) > 0.004 && ($parts === null ? $r['up'] : in_array($r['part_id'], $parts, true)))->keyBy('item_id');
            foreach ($rows->keys()->chunk(500) as $i => $some) {
                Background::step($i * 500, $rows->count());
                PriceListItem::whereIn('id', $some)->lockForUpdate()->get()->each(fn ($i) => $i->update(['price' => $rows[$i->id]['better']]));
            }

            return $rows->count();
        });
    }

    /** Parts of the file nobody typed a price for: their price follows the cost by itself. */
    public function byThemselves(SupplierPriceList $file, PriceList $prices): int
    {
        return Part::active()->whereIn('id', $file->items()->whereNotNull('part_id')->select('part_id'))->whereNotIn('id', PriceListItem::where('price_list_id', $prices->id)->select('part_id'))->count();
    }
}
