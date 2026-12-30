<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\BinLocation;
use App\Models\Branch;
use App\Models\Part;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Services\BranchContext;
use App\Services\CarNumbers;
use App\Support\ListExport;
use App\Support\ListRows;
use App\Support\StockFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class StockLevelController extends Controller
{
    use ListQuery;

    private const FILTERS = ['state', 'category_id', 'brand_id', 'supplier_id', 'bin_id', 'qty_min', 'qty_max', 'still_days', 'branch_id'];

    private function levelsQuery(Request $request): Builder
    {
        // The whole list by part number: read it in that order and stop after a page, instead of sorting all of it.
        $narrowed = $request->filled('search') || $request->boolean('below_reorder') || collect(self::FILTERS)->contains(fn ($f) => $request->filled($f));
        $whole = ! $narrowed && in_array($request->query('sort', 'part_number'), ['part_number', ''], true) && DB::getDriverName() !== 'sqlite';

        $state = $request->string('state')->toString();
        $available = 'stock_levels.qty_on_hand - stock_levels.qty_reserved';

        return $this->listApply(
            StockFilters::parts(StockLevel::seen()->with(['branch:id,name', 'binLocation:id,code'])
                ->when($whole, fn ($q) => $q->fromRaw('parts FORCE INDEX (parts_part_number_unique) STRAIGHT_JOIN stock_levels ON stock_levels.part_id = parts.id'), fn ($q) => $q->join('parts', 'parts.id', '=', 'stock_levels.part_id'))
                ->select('stock_levels.*', 'parts.part_number', 'parts.description')
                ->when($request->integer('branch_id'), fn ($q, $id) => $q->where('stock_levels.branch_id', $id))
                ->when($request->string('search')->toString(), fn ($q, $s) => Part::narrow($q->whereNull('parts.deleted_at'), app(CarNumbers::class)->read($s), 'parts.id'))
                ->when($request->boolean('below_reorder'), fn ($q) => $q
                    ->whereColumn('qty_on_hand', '<=', 'reorder_point')->where('reorder_point', '>', 0))
                ->when($state === 'in', fn ($q) => $q->whereRaw("{$available} > 0"))
                ->when($state === 'out', fn ($q) => $q->where('stock_levels.qty_on_hand', 0))
                ->when($state === 'negative', fn ($q) => $q->where('stock_levels.qty_on_hand', '<', 0))
                ->when($state === 'low', fn ($q) => $q->whereColumn('stock_levels.qty_on_hand', '<=', 'stock_levels.reorder_point')->where('stock_levels.reorder_point', '>', 0))
                ->when($state === 'reserved', fn ($q) => $q->where('stock_levels.qty_reserved', '>', 0))
                ->when($state === 'no_shelf', fn ($q) => $q->whereNull('stock_levels.bin_location_id'))
                ->when($request->integer('bin_id'), fn ($q, $id) => $q->where('stock_levels.bin_location_id', $id))
                ->when($request->integer('supplier_id'), fn ($q, $id) => $q->whereIn('stock_levels.part_id', DB::table('approved_suppliers')->where('supplier_id', $id)->select('part_id')))
                ->when(is_numeric($request->query('qty_min')), fn ($q) => $q->where('stock_levels.qty_on_hand', '>=', (float) $request->query('qty_min')))
                ->when(is_numeric($request->query('qty_max')), fn ($q) => $q->where('stock_levels.qty_on_hand', '<=', (float) $request->query('qty_max')))
                // Stands still: on the shelf, and neither sold nor used on a job in this many days.
                ->when($request->integer('still_days'), fn ($q, $days) => $q->where('stock_levels.qty_on_hand', '>', 0)->whereNotExists(fn ($s) => $s->from('stock_ledger as s')
                    ->whereColumn('s.part_id', 'stock_levels.part_id')->whereColumn('s.branch_id', 'stock_levels.branch_id')
                    ->whereIn('s.transaction_type', ['SALE', 'JOB_CARD_OUT'])->where('s.created_at', '>=', now()->subDays($days)))), $request),
            $request,
            [
                'sortable' => [
                    'part_number' => 'parts.part_number', 'description' => 'parts.description',
                    'qty_on_hand' => 'stock_levels.qty_on_hand', 'qty_reserved' => 'stock_levels.qty_reserved',
                    'average_cost' => 'stock_levels.average_cost', 'reorder_point' => 'stock_levels.reorder_point',
                ],
                'defaultSort' => ['parts.part_number' => 'asc'],
                'oneOrder' => $whole, // the index of stock_levels gives the branches of a part in their order
            ]
        );
    }

    /** Stock-on-hand valuation as a CSV or PDF export (honours branch/search/reorder filters). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->levelsQuery($request), fn ($l) => [
                $l->part_number, $l->description, $l->branch?->name, $l->binLocation?->code,
                number_format((float) $l->qty_on_hand, 2, '.', ''),
                number_format((float) $l->qty_reserved, 2, '.', ''),
                number_format((float) $l->qty_on_hand - (float) $l->qty_reserved, 2, '.', ''),
                number_format((float) $l->average_cost, 2, '.', ''),
                number_format((float) $l->qty_on_hand * (float) $l->average_cost, 2, '.', ''),
                number_format((float) $l->reorder_point, 2, '.', ''),
            ]);

        return ListExport::respond($request, 'stock-on-hand', 'Stock on Hand', [
            'Part #', 'Description', 'Branch', 'Shelf', 'On hand', 'Reserved', 'Available', 'Avg cost', 'Stock value', 'Lowest quantity',
        ], $rows);
    }

    public function index(Request $request): Response
    {
        $levels = $this->levelsQuery($request)
            ->pages(25)
            ->withQueryString()
            ->through(fn ($l) => [
                'id' => $l->id,
                'part_id' => $l->part_id,
                'part_number' => $l->part_number,
                'description' => $l->description,
                'branch_id' => $l->branch_id,
                'branch' => $l->branch?->name,
                'bin_id' => $l->bin_location_id,
                'bin' => $l->binLocation?->code,
                'qty_on_hand' => (float) $l->qty_on_hand,
                'qty_reserved' => (float) $l->qty_reserved,
                'qty_available' => (float) $l->qty_on_hand - (float) $l->qty_reserved,
                'average_cost' => (float) $l->average_cost,
                'stock_value' => round((float) $l->qty_on_hand * (float) $l->average_cost, 2),
                'reorder_point' => (float) $l->reorder_point,
            ]);

        $totals = $this->levelsQuery($request)->reorder()->toBase()
            ->select(DB::raw('SUM(stock_levels.qty_on_hand) as units, SUM(stock_levels.qty_on_hand * stock_levels.average_cost) as v'))->first();

        return Inertia::render('Inventory/Stock/Index', [
            'levels' => $levels,
            'branches' => app(BranchContext::class)->choices(),
            'filters' => $this->listFilters($request, [...self::FILTERS, 'below_reorder']),
            'categories' => StockFilters::categories(),
            'brands' => StockFilters::brands(),
            'suppliers' => Supplier::orderBy('name')->whereIn('id', DB::table('approved_suppliers')->select('supplier_id'))->get(['id', 'name']),
            'bins' => BinLocation::whereIn('id', StockLevel::seen()->whereNotNull('bin_location_id')->select('bin_location_id'))->orderBy('code')->get(['id', 'code']),
            // What the filtered list adds up to, not only this page.
            'totalValue' => round((float) $totals->v, 2),
            'totalUnits' => round((float) $totals->units, 2),
        ]);
    }
}
