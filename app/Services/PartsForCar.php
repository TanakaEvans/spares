<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PartFitment;
use App\Support\Keep;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * "What fits this car?", one page at a time (8.4). A make can have tens of thousands of parts, so the database
 * searches, counts and sorts, and only the parts on the page are priced.
 */
class PartsForCar
{
    public const PAGE = 25;

    /** Prices are worked out, not stored: more parts than this are not sorted by price. */
    public const PRICE_SORT = 1000;

    public function __construct(private readonly PosTerminalService $till, private readonly PricingService $pricing) {}

    /**
     * @param  array{make:int,model:?int,variant:?int,year:?int}  $car
     * @param  array{q:string,category:?int,in_stock:bool,sort:string}  $want
     * @return array{results:LengthAwarePaginator,summary:array}
     */
    public function page(array $car, array $want, ?Branch $branch, int $page): array
    {
        $branchId = $branch?->id ?? 0;
        $all = fn () => Part::query()->active()->whereIn('parts.id', $this->fits($car)->select('part_id'));
        $asked = null; // the words are looked up once, for the counts and for the page
        $found = function () use ($all, $want, $branchId, &$asked) {
            $asked ??= $all()
                ->when($want['q'] !== '', fn (Builder $q) => $q->search($want['q']))
                ->when($want['in_stock'], fn (Builder $q) => $q->whereExists($this->lies($branchId)));

            return clone $asked;
        };

        $everything = Keep::ifSlow('fits.'.implode('.', array_map(intval(...), $car)), 300, fn () => $this->perCategory($all()));
        $counts = $want['q'] === '' && ! $want['in_stock'] ? $everything : $this->perCategory($found());
        $names = PartCategory::whereIn('id', array_keys($counts))->pluck('name', 'id');
        $categories = collect($counts)->map(fn (int $n, int $id) => ['id' => $id, 'name' => $names[$id] ?? '', 'count' => $n]);

        $picked = $want['category'] === null ? $categories : $categories->where('id', $want['category']);
        $total = (int) $picked->sum('count');
        $page = max(1, min($page, (int) ceil($total / self::PAGE)));
        $rows = $want['category'] === null ? $found : fn () => $found()->where('category_id', $want['category']);
        $canSortByPrice = $total <= self::PRICE_SORT;
        $from = ($page - 1) * self::PAGE;

        $ids = match (true) {
            $total === 0 => [],
            $want['sort'] === 'description' => $this->byDescription($rows(), $from, self::PAGE),
            $want['sort'] === 'stock' => $this->byStock($rows, $branchId, $from),
            $want['sort'] === 'price' && $canSortByPrice => $this->byPrice($rows(), $branchId, $from),
            default => $this->byCategory($found, $picked, $from),
        };

        return [
            'results' => new LengthAwarePaginator($this->rows($ids, $car, $branch), $total, self::PAGE, $page),
            'summary' => [
                'all' => array_sum($everything),
                'in_stock' => $all()->whereExists($this->lies($branchId))->count(),
                'found' => (int) $categories->sum('count'),
                'categories' => $categories->sortByDesc('count')->values()->all(),
                'price_sort' => $canSortByPrice,
            ],
        ];
    }

    private function fits(array $car): Builder
    {
        return PartFitment::forVehicle($car['make'], $car['model'], $car['variant'], $car['year']);
    }

    /** Free to sell in this branch. */
    private function lies(int $branchId): \Closure
    {
        return fn ($q) => $q->selectRaw('1')->from('stock_levels as sl')->whereColumn('sl.part_id', 'parts.id')->where('sl.branch_id', $branchId)->whereColumn('sl.qty_on_hand', '>', 'sl.qty_reserved');
    }

    /** @return array<int, int> category => how many */
    private function perCategory(Builder $parts): array
    {
        return $parts->toBase()->groupBy('category_id')->selectRaw('category_id, COUNT(*) as n')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->category_id => (int) $r->n])->all();
    }

    private function byDescription(Builder $parts, int $from, int $size): array
    {
        return $parts->orderBy('description')->orderBy('parts.id')->offset($from)->limit($size)->pluck('parts.id')->all();
    }

    /** How many lie in each category is known, so only the categories of this page are sorted, never all parts. */
    private function byCategory(\Closure $found, Collection $categories, int $from): array
    {
        $ids = [];
        foreach ($categories->sortBy(fn ($c) => mb_strtolower($c['name'])) as $c) {
            if ($from >= $c['count']) {
                $from -= $c['count'];

                continue;
            }
            array_push($ids, ...$this->byDescription($found()->where('category_id', $c['id']), $from, self::PAGE - count($ids)));
            $from = 0;
            if (count($ids) >= self::PAGE) {
                break;
            }
        }

        return $ids;
    }

    /** What lies here, most first; then everything else. */
    private function byStock(\Closure $rows, int $branchId, int $from): array
    {
        $here = $rows()->join('stock_levels as here', fn ($j) => $j->on('here.part_id', '=', 'parts.id')->where('here.branch_id', $branchId))
            ->whereColumn('here.qty_on_hand', '>', 'here.qty_reserved');
        $count = (clone $here)->count();
        $ids = $from < $count
            ? $here->orderByRaw('here.qty_on_hand - here.qty_reserved DESC')->orderBy('parts.description')->orderBy('parts.id')->offset($from)->limit(self::PAGE)->pluck('parts.id')->all()
            : [];
        $left = self::PAGE - count($ids);

        return $left ? [...$ids, ...$this->byDescription($rows()->whereNotExists($this->lies($branchId)), max(0, $from - $count), $left)] : $ids;
    }

    private function byPrice(Builder $parts, int $branchId, int $from): array
    {
        $prices = $this->pricing->many($parts->orderBy('description')->pluck('parts.id')->all(), null, $branchId);

        // Without a price: last.
        return collect($prices)->map(fn ($p) => $p['price'] ?? INF)->sort()->keys()->slice($from, self::PAGE)->values()->all();
    }

    /** The parts of one page, as the till shows them. */
    private function rows(array $ids, array $car, ?Branch $branch): Collection
    {
        $parts = Part::with(['category:id,name', 'brand:id,name', 'stockLevels:id,part_id,qty_on_hand,qty_reserved', 'supersededBy.newPart:id,part_number'])
            ->whereIn('id', $ids)->get()->sortBy(fn (Part $p) => array_search($p->id, $ids, true))->values();
        $byId = $parts->keyBy('id');
        // Which model(s) each part's matching fitment names; no model = the whole make.
        $fits = $this->fits($car)->whereIn('part_id', $ids)->with('make:id,name', 'model:id,name')->get()->groupBy('part_id')->map(fn ($g) => $g
            ->map(fn (PartFitment $f) => [
                'model_id' => $f->model_id,
                'label' => trim(($f->make?->name ?? '').' '.($f->model?->name ?? 'all models')),
                'years' => trim(($f->year_from ?? '').'–'.($f->year_to ?? ''), '–') ?: null,
                'engine_code' => $f->engine_code,
                'confirmed' => (bool) $f->confirmed,
            ])
            ->unique(fn ($f) => $f['model_id'].'|'.$f['years'].'|'.$f['engine_code'])
            ->values());

        // No branch yet (fresh install): still list what fits, just without the till's prices and stock.
        $rows = $branch
            ? $this->till->present($parts, $branch, null)
            : $parts->map(fn (Part $p) => [
                'id' => $p->id, 'part_number' => $p->part_number, 'description' => $p->description,
                'oem_number' => $p->oem_number, 'category' => $p->category?->name, 'price' => 0.0, 'priced' => false,
                'on_hand' => 0.0, 'available' => 0.0, 'reorder_point' => 0.0, 'bin' => null,
                'superseded_by' => $p->supersededBy?->newPart?->part_number, 'discontinued' => (bool) $p->is_discontinued,
            ]);

        return $rows->map(fn (array $row) => $row + [
            'category_id' => $byId[$row['id']]->category_id,
            'brand_id' => $byId[$row['id']]->brand_id,
            'brand' => $byId[$row['id']]->brand?->name,
            'is_oem' => (bool) $byId[$row['id']]->is_oem,
            'all_branches' => round((float) $byId[$row['id']]->stockLevels->sum(fn ($l) => (float) $l->qty_on_hand - (float) $l->qty_reserved), 2),
            'fits' => $fits->get($row['id'], collect())->values(),
        ])->values();
    }
}
