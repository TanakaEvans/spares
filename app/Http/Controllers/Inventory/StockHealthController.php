<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\StockHealth;
use App\Models\StockLevel;
use App\Services\AuditLogService;
use App\Services\Background;
use App\Services\BranchContext;
use App\Services\BusinessRules;
use App\Services\PricingService;
use App\Services\StockHealthService;
use App\Services\SupervisorApprovalService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Stock health (docs/modules/01-inventory-management/1.11-stock-health.md). */
class StockHealthController extends Controller
{
    use ListQuery;

    private const FIRST = ['little' => ['days_left' => 'asc'], 'fast' => ['profit' => 'desc'], 'slow' => ['spare_value' => 'desc'], 'dead' => ['spare_value' => 'desc'], 'much' => ['spare_value' => 'desc']];

    public function __construct(private readonly StockHealthService $health) {}

    public function index(Request $request, PricingService $pricing, BranchContext $branches): Response
    {
        $this->health->freshen();
        $tab = $this->tab($request);
        $days = $this->health->days();
        $page = $tab === 'types' ? null : $this->rows($request, $tab)->pages(25)->withQueryString();
        $prices = [];
        $levels = collect();
        if ($page) {
            foreach ($page->getCollection()->groupBy('branch_id') as $branch => $rows) {
                $prices[$branch] = $pricing->many($rows->pluck('part_id')->all(), null, $branch);
            }
            $levels = StockLevel::whereIn('part_id', $page->pluck('part_id'))->get(['id', 'part_id', 'branch_id', 'reorder_point', 'qty_on_order'])->keyBy(fn ($l) => "{$l->branch_id}|{$l->part_id}");
        }

        return Inertia::render('Inventory/StockHealth', [
            'tab' => $tab, 'tabs' => [...StockHealth::STATES, 'types' => 'Part types'], 'filters' => $this->listFilters($request, ['tab', 'type']),
            'days' => $days, 'totals' => $request->user()->mayUse('see.cost') ? $this->health->totals() : null, 'workedAt' => $this->health->workedAt()?->toIso8601String(),
            'types' => $tab === 'types' && $request->user()->mayUse('see.cost') ? $this->health->types() : null, 'manyBranches' => $branches->seen() === null && Branch::where('status', 'active')->count() > 1,
            'rows' => $page?->through(function (StockHealth $r) use ($prices, $levels, $pricing, $days) {
                $level = $levels->get("{$r->branch_id}|{$r->part_id}");
                $known = $prices[$r->branch_id][$r->part_id];
                $rate = $pricing->rateFor($r->part_id);
                $incl = fn (?float $excl) => $excl === null ? null : $pricing->computeLine(1, $excl, 0, $rate)['line_total_incl'];

                return $r->only(['id', 'part_id', 'qty', 'value', 'sold', 'profit', 'grade', 'days_left', 'spare_qty', 'spare_value']) + [
                    'part_number' => $r->part?->part_number, 'description' => $r->part?->description, 'branch' => $r->branch?->name, 'last_sold_on' => $r->last_sold_on?->toDateString(),
                    'price' => $incl($known['price']), 'cost' => $incl($known['cost'] ?: null),
                    'suggested' => $known['price'] === null ? null : $incl(max($known['cost'], round($known['price'] * (1 - $days['off'] / 100), 2))),
                    'level_id' => $level?->id, 'on_order' => (float) $level?->qty_on_order, 'lowest' => (float) $level?->reorder_point,
                    'keep' => (int) max(1, ceil($r->per_day * $days['little'])), 'order' => (int) max(1, ceil($r->per_day * $days['order'])),
                ];
            }),
        ]);
    }

    public function refresh(Request $request): RedirectResponse
    {
        if ($this->health->takesLong() && ($later = app(Background::class)->later($request, 'Stock health'))) {
            return $later;
        }
        $this->health->workOut();

        return back()->with('success', 'Worked out again.');
    }

    public function export(Request $request): HttpResponse
    {
        $this->health->freshen();
        $tab = $this->tab($request);
        if ($tab === 'types') {
            return ListExport::respond($request, 'stock-health-part-types', 'Stock health: part types', ['Part type', 'Parts', 'Value', 'Profit', 'Dead stock value', 'Profit for each 100 in a year'],
                array_map(fn ($t) => [$t['name'], $t['parts'], $t['value'], $t['profit'], $t['dead_value'], $t['return_pct']], $this->health->types()));
        }

        return ListExport::respond($request, "stock-health-{$tab}", 'Stock health: '.StockHealth::STATES[$tab], ['Part', 'Description', 'Branch', 'In stock', 'Value', 'Sold', 'Profit', 'Rank', 'Days left', 'Last sold', 'More than needed'],
            new ListRows($this->rows($request, $tab), fn (StockHealth $r) => [$r->part?->part_number, $r->part?->description, $r->branch?->name, $r->qty, $r->value, $r->sold, $r->profit, $r->grade, $r->days_left, $r->last_sold_on?->toDateString(), $r->spare_qty]));
    }

    /** A lower price on the usual list, to get rid of what stands still. */
    public function clearOut(Request $request, StockHealth $row, PricingService $pricing, BusinessRules $rules, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['price' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'supervisor_username' => ['nullable', 'string', 'max:150'], 'supervisor_password' => ['nullable', 'string', 'max:200']], ['price.gt' => 'The price must be more than zero.']);
        $part = Part::findOrFail($row->part_id);
        $excl = round($data['price'] / (1 + $pricing->rateFor($part->id) / 100), 2);
        $cost = $pricing->costFor($part->id, $row->branch_id);
        if ($excl < round($cost, 2) - 0.004) {
            $under = $rules->pointsUnder($excl, $cost, $row->branch_id);
            $what = ['part' => $part->part_number, 'price' => $excl, 'cost' => $cost];
            if ($rules->passes($request->user(), 'low_price', $under, $row->branch_id)) {
                $audit->record('sales.clear_out_below_cost', $part, after: $what, userId: $request->user()->id, branchId: $row->branch_id);
            } else {
                try {
                    app(SupervisorApprovalService::class)->approve($data['supervisor_username'] ?? null, $data['supervisor_password'] ?? null, config('business_rules.low_price.approve'), 'sales.clear_out_below_cost', $what, $request->user()->id,
                        'low_price', $under, $row->branch_id, "Clear out {$part->part_number} under its cost");
                } catch (DomainException $e) {
                    return back()->withErrors(['approval' => 'This is less than the part cost. '.$e->userMessage()]);
                }
            }
        }
        $list = PriceList::where('is_default', true)->firstOrFail();
        $item = PriceListItem::firstOrNew(['price_list_id' => $list->id, 'part_id' => $part->id]);
        $new = ! $item->exists;
        $item->fill(['price' => $excl])->save();
        if ($new) { // a change is written down by itself, a first price is not
            $audit->record('sales.clear_out_price', $part, after: ['price' => $excl], userId: $request->user()->id, branchId: $row->branch_id);
        }

        return back()->with('success', "{$part->part_number} has its new price. Print a new label for the shelf.");
    }

    private function tab(Request $request): string
    {
        $tab = (string) $request->query('tab');

        return $tab === 'types' || isset(StockHealth::STATES[$tab]) ? $tab : 'little';
    }

    private function rows(Request $request, string $tab): Builder
    {
        return $this->listApply(
            StockHealth::seen()->with('part:id,part_number,description', 'branch:id,name')->where($tab === 'fast' ? ['grade' => 'A'] : ['state' => $tab])
                ->when($request->integer('type'), fn ($q, $type) => $q->whereHas('part', fn ($p) => $p->where('category_id', $type))),
            $request,
            ['searchable' => ['part.part_number', 'part.description'], 'sortable' => array_combine($k = ['qty', 'value', 'sold', 'profit', 'days_left', 'last_sold_on', 'spare_value'], $k), 'defaultSort' => self::FIRST[$tab]],
        )->orderBy('id');
    }
}
