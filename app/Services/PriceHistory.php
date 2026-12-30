<?php

namespace App\Services;

use App\Models\PriceChange;
use App\Models\PriceListItem;
use App\Models\SupplierPriceListItem;

/** Writes down every change of a price. The models of the prices call this by themselves. */
class PriceHistory
{
    public function selling(PriceListItem $item, ?float $old, ?float $new): void
    {
        $this->write([['part_id' => $item->part_id, 'price_list_id' => $item->price_list_id, 'old' => $old, 'new' => $new]], 'price');
        app(ExceptionAlerts::class)->repriced($item, $old, $new);
    }

    /** Only the list in use counts: a file nobody used yet changes nothing. */
    public function cost(SupplierPriceListItem $item, ?float $old, ?float $new): void
    {
        if ($item->part_id && $item->priceList?->status === 'active') {
            $this->write([['part_id' => $item->part_id, 'supplier_id' => $item->priceList->supplier_id, 'old' => $old, 'new' => $new]], 'cost');
        }
    }

    /** @param list<array<string, mixed>> $rows */
    public function write(array $rows, string $kind): void
    {
        $rows = array_filter($rows, fn ($r) => $r['old'] === null || $r['new'] === null ? $r['old'] !== $r['new'] : abs($r['old'] - $r['new']) > 0.00004);
        $with = ['kind' => $kind, 'price_list_id' => null, 'supplier_id' => null, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()];
        foreach (array_chunk(array_values($rows), 500) as $some) {
            PriceChange::insert(array_map(fn ($r) => array_merge($with, $r), $some));
        }
    }
}
