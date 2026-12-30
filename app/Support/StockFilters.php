<?php

namespace App\Support;

use App\Models\PartBrand;
use App\Models\PartCategory;
use Illuminate\Http\Request;

/** The part type and brand filters of the stock lists. */
class StockFilters
{
    /** Narrow a query that has the parts table (or a model of it) to a part type, with all under it, and a brand. */
    public static function parts($query, Request $request)
    {
        return $query
            ->when($request->integer('category_id'), fn ($q, $id) => $q->whereIn('parts.category_id', self::under($id)))
            ->when($request->integer('brand_id'), fn ($q, $id) => $q->where('parts.brand_id', $id));
    }

    /** @return list<array{0:int,1:string}> */
    public static function categories(): array
    {
        $all = PartCategory::orderBy('name')->get(['id', 'name', 'parent_id'])->keyBy('id');

        return $all->map(fn ($c) => [$c->id, ($all[$c->parent_id] ?? null) ? $all[$c->parent_id]->name.' › '.$c->name : $c->name])->sortBy(1)->values()->all();
    }

    /** @return list<array{0:int,1:string}> */
    public static function brands(): array
    {
        return PartBrand::orderBy('name')->get(['id', 'name'])->map(fn ($b) => [$b->id, $b->name])->all();
    }

    /** @return list<int> */
    private static function under(int $id): array
    {
        $children = PartCategory::get(['id', 'parent_id'])->groupBy('parent_id');
        $ids = [$id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($children[$ids[$i]] ?? [] as $child) {
                if (! in_array($child->id, $ids, true)) {
                    $ids[] = $child->id;
                }
            }
        }

        return $ids;
    }
}
