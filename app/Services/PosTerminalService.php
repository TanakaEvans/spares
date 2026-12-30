<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\VehicleModel;
use App\Models\VehicleMake;
use App\Models\Supplier;
use App\Models\PartFitment;
use App\Models\PartBrand;
use App\Models\BinLocation;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Support\Keep;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-side of the till (Module 2.1): everything the counter needs to find,
 * price and fetch a part in one round trip — price for this customer, stock
 * available here, the bin to walk to, category and supersession notice —
 * plus the idle-screen helpers (top sellers, category browse, today's takings).
 * Posting stays in SalesPostingService.
 */
class PosTerminalService
{
    public function __construct(private readonly PricingService $pricing, private readonly PartTax $tax) {}

    /** Free-text / exact / category search, in-stock parts first. */
    public function lookup(Branch $branch, ?Customer $customer, string $q = '', bool $exact = false, ?int $categoryId = null, int $limit = 20, ?array $read = null, array $filters = []): Collection
    {
        $query = Part::query()->active()->with(['category:id,name', 'supersededBy.newPart:id,part_number']);

        if ($exact) {
            $query->where(fn ($x) => $x->where('part_number', $q)->orWhere('barcode_ean', $q)->orWhere('barcode_code128', $q))->limit(1);
        } else {
            if ($categoryId) {
                $ids = PartCategory::where('id', $categoryId)->orWhere('parent_id', $categoryId)->pluck('id');
                $ids = $ids->merge(PartCategory::whereIn('parent_id', $ids)->pluck('id'))->unique();
                $query->whereIn('category_id', $ids);
            }
            $this->narrowTo($query, $filters, $branch);
            // The words are looked up when asked for: mostly the parts that lie here fill the list already.
            $read ??= $q !== '' ? app(CarNumbers::class)->read($q) : null;
            $asked = null;
            $matches = function () use ($query, $read, &$asked) {
                $asked ??= $read ? Part::narrow(clone $query, $read) : $query;

                return clone $asked;
            };
            // What lies here first. Two questions, because sorting every match of a common word takes long.
            $lies = fn ($q) => $q->from('stock_levels as sl')->whereColumn('sl.part_id', 'parts.id')->where('sl.branch_id', $branch->id)->where('sl.qty_on_hand', '>', 0);
            $some = $read && ! $read['fits'] && ! isset($read['engines']) && ! $categoryId ? PartWords::here($read['asked'], $branch->id) : null;
            $here = $some ? (clone $query)->whereIntegerInRaw('id', $some['ids']) : $matches()->whereExists($lies);
            $found = $here->orderBy('part_number')->limit($limit)->get();
            if ($found->count() < $limit && $some && ! $some['all']) {
                $found = $matches()->whereExists($lies)->orderBy('part_number')->limit($limit)->get(); // too many of those few are not sold any more
            }
            if ($found->count() < $limit && empty($filters['in_stock'])) {
                $found = $found->concat($matches()->whereNotExists($lies)->orderBy('part_number')->limit($limit - $found->count())->get());
            }

            return $this->present($found, $branch, $customer);
        }

        return $this->present($query->get(), $branch, $customer);
    }

    /** The filters of the till: the car, brand, supplier, shelf and only what lies here. */
    private function narrowTo($query, array $filters, Branch $branch): void
    {
        $id = fn (string $key) => (int) ($filters[$key] ?? 0);
        $engine = trim((string) ($filters['engine'] ?? ''));

        // One car: make, model, year and engine must be true of the same line of the parts list.
        if ($id('make_id') || $id('model_id') || $id('year') || $engine !== '') {
            $query->whereIn('parts.id', PartFitment::query()
                ->when($id('make_id'), fn ($q, $v) => $q->where('make_id', $v))
                ->when($id('model_id'), fn ($q, $v) => $q->where('model_id', $v))
                ->when($id('year'), fn ($q, $year) => $q->where(fn ($y) => $y->whereNull('year_from')->orWhere('year_from', '<=', $year))->where(fn ($y) => $y->whereNull('year_to')->orWhere('year_to', '>=', $year)))
                ->when($engine !== '', fn ($q) => $q->where('engine_code', $engine))
                ->select('part_id'));
        }
        $query->when($id('brand_id'), fn ($q, $v) => $q->where('parts.brand_id', $v))
            ->when($id('supplier_id'), fn ($q, $v) => $q->whereIn('parts.id', DB::table('approved_suppliers')->where('supplier_id', $v)->select('part_id')))
            ->when($id('bin_id') || ! empty($filters['in_stock']), fn ($q) => $q->whereIn('parts.id', DB::table('stock_levels')->where('branch_id', $branch->id)
                ->when($id('bin_id'), fn ($s, $v) => $s->where('bin_location_id', $v))
                ->when(! empty($filters['in_stock']), fn ($s) => $s->where('qty_on_hand', '>', 0))
                ->select('part_id')));
    }

    /** What the filters of the till can be set to: only what some part really has. */
    public function filterChoices(Branch $branch): array
    {
        return Keep::ifSlow("till.filters.{$branch->id}", 600, fn () => [
            'makes' => VehicleMake::whereIn('id', PartFitment::select('make_id'))->orderBy('name')->get(['id', 'name'])->toArray(),
            'models' => VehicleModel::whereIn('id', PartFitment::select('model_id'))->orderBy('name')->get(['id', 'make_id', 'name'])->toArray(),
            'engines' => PartFitment::whereNotNull('engine_code')->distinct()->orderBy('engine_code')->pluck('engine_code')->all(),
            'brands' => PartBrand::whereIn('id', Part::active()->select('brand_id'))->orderBy('name')->get(['id', 'name'])->toArray(),
            'suppliers' => Supplier::whereIn('id', DB::table('approved_suppliers')->select('supplier_id'))->orderBy('name')->get(['id', 'name'])->toArray(),
            'bins' => BinLocation::whereIn('id', StockLevel::where('branch_id', $branch->id)->whereNotNull('bin_location_id')->select('bin_location_id'))->orderBy('code')->get(['id', 'code'])->toArray(),
        ]);
    }

    /** Price + stock + bin rows for the till, in the given order. */
    public function present(Collection $parts, Branch $branch, ?Customer $customer): Collection
    {
        $levels = StockLevel::with('binLocation:id,code')
            ->where('branch_id', $branch->id)->whereIn('part_id', $parts->pluck('id'))
            ->get()->keyBy('part_id');

        $deposits = app(FeatureService::class)->enabled('sales.cores');

        $tax = $this->tax->many($parts->pluck('id')->all());

        $prices = $this->pricing->many($parts->pluck('id')->all(), $customer, $branch->id);

        return $parts->map(function (Part $p) use ($levels, $prices, $deposits, $tax) {
            $priceInfo = $prices[$p->id];
            $priced = $priceInfo['price'] !== null;
            $level = $levels->get($p->id);

            return [
                'id' => $p->id,
                'part_number' => $p->part_number,
                'description' => $p->description,
                'oem_number' => $p->oem_number,
                'category' => $p->category?->name,
                'price' => round($priceInfo['price'] ?? 0, 2),
                'priced' => $priced,
                'price_source' => $priceInfo['source'], // list | rule | auto | special | none
                'special' => $priceInfo['special'] ?? null,
                'was' => isset($priceInfo['was']) ? round($priceInfo['was'], 2) : null,
                'cost' => round($priceInfo['cost'], 2),
                'on_hand' => (float) ($level->qty_on_hand ?? 0),
                'available' => $level ? round($level->qty_available, 2) : 0.0,
                'reorder_point' => (float) ($level->reorder_point ?? 0),
                'bin' => $level?->binLocation?->code,
                'superseded_by' => $p->supersededBy?->newPart?->part_number,
                'discontinued' => (bool) $p->is_discontinued,
                'vat_type' => $tax[$p->id]['vat_type'],
                'by_measure' => (bool) $p->sold_by_measure,
                'deposit' => $deposits ? (float) $p->deposit_amount : 0.0,
            ];
        })->values();
    }

    /** Best sellers at this branch over the last N days — the idle screen's quick tiles. */
    public function topSellers(Branch $branch, int $days = 30, int $limit = 12): Collection
    {
        $ids = collect(Keep::ifSlow("till.best.{$branch->id}.{$days}.{$limit}", 600, fn () => DB::table('sales_document_lines as l')
            ->join('sales_documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.document_type', 'invoice')->where('d.branch_id', $branch->id)
            ->where('d.document_date', '>=', now()->subDays($days)->toDateString())
            ->groupBy('l.part_id')->orderByRaw('SUM(l.qty) DESC')->limit($limit)
            ->pluck('l.part_id')->all()));

        if ($ids->isEmpty()) {
            return collect();
        }
        $parts = Part::active()->with(['category:id,name', 'supersededBy.newPart:id,part_number'])->whereIn('id', $ids)->get()
            ->sortBy(fn ($p) => $ids->search($p->id))->values();

        return $this->present($parts, $branch, null);
    }

    /** Top-level categories that actually hold active parts, with counts (sub-trees rolled up). */
    public function categories(): Collection
    {
        $counts = Keep::ifSlow('till.categories', 600, fn () => Part::active()->groupBy('category_id')->selectRaw('category_id, COUNT(*) n')->pluck('n', 'category_id')->all());
        $all = PartCategory::where('is_active', true)->get(['id', 'name', 'parent_id', 'sort_order']);
        $byId = $all->keyBy('id');
        $root = function ($c) use ($byId) {
            for ($i = 0; $c->parent_id && $i < 5; $i++) {
                $c = $byId[$c->parent_id] ?? $c;
            }

            return $c;
        };

        $totals = [];
        foreach ($all as $c) {
            $r = $root($c);
            $totals[$r->id] = ($totals[$r->id] ?? 0) + (int) ($counts[$c->id] ?? 0);
        }

        return $all->whereNull('parent_id')->filter(fn ($c) => ($totals[$c->id] ?? 0) > 0)
            ->sortBy('sort_order')
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'count' => $totals[$c->id]])->values();
    }

    /** This cashier's posted sales today at this branch (header strip). */
    public function todayFor(int $userId, Branch $branch): array
    {
        $row = SalesDocument::where('document_type', 'invoice')->where('branch_id', $branch->id)
            ->where('salesperson_id', $userId)->onDay('document_date', now()->toDateString())
            ->selectRaw('COUNT(*) n, COALESCE(SUM(total_incl), 0) total')->first();

        return ['count' => (int) $row->n, 'total' => round((float) $row->total, 2)];
    }

    /** What the till shows the moment a sale posts. */
    public function completedSummary(SalesDocument $invoice): array
    {
        $invoice->loadMissing('payments.way', 'customer:id,name', 'lines:id,document_id');

        return [
            'id' => $invoice->id,
            'number' => $invoice->document_number,
            'total' => (float) $invoice->total_incl,
            'customer' => $invoice->customer?->name,
            'lines' => $invoice->lines->count(),
            'changes' => $invoice->payments->map->change()->filter()->values()->all(),
            'deposits' => (float) $invoice->deposits_total,
            'methods' => $invoice->payments->map->forPage()->values()->all(),
        ];
    }
}
