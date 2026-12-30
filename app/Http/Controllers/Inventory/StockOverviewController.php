<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\StockLedgerEntry;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\JobPartsService;
use App\Services\ReorderService;
use App\Support\ListPage;
use App\Support\StockFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Stock in one view, and everything that went in or out. */
class StockOverviewController extends Controller
{
    /** The kinds of movement in plain words. */
    public const SAY = [
        'PURCHASE_RECEIPT' => 'Goods received', 'ADJUSTMENT_IN' => 'Corrected up', 'TRANSFER_IN' => 'Came from a branch', 'OPENING_BALANCE' => 'Opening stock', 'RETURN_IN' => 'Brought back', 'ASSEMBLY_IN' => 'Kit packed or opened',
        'SALE' => 'Sold', 'ADJUSTMENT_OUT' => 'Corrected down', 'TRANSFER_OUT' => 'Sent to a branch', 'RETURN_OUT' => 'Sent back to the supplier', 'JOB_CARD_OUT' => 'Used on a job', 'ASSEMBLY_OUT' => 'Used for a kit',
    ];

    /** Where the paper behind a movement can be opened: class name => kind of link. */
    private const PAPERS = ['SalesDocument' => 'invoice', 'GoodsReceivedNote' => 'grn', 'StockAdjustment' => 'adjustment', 'StockTransfer' => 'transfer', 'JobCard' => 'job', 'SupplierReturn' => 'supplier_return'];

    /** @var array<string, ?string> document numbers already looked up for this list */
    private array $numbers = [];

    private const NUMBER_OF = ['SalesDocument' => ['sales_documents', 'document_number'], 'GoodsReceivedNote' => ['goods_received_notes', 'grn_number'], 'StockAdjustment' => ['stock_adjustments', 'adjustment_number'],
        'StockTransfer' => ['stock_transfers', 'transfer_number'], 'JobCard' => ['job_cards', 'job_number'], 'SupplierReturn' => ['supplier_returns', 'return_number']];

    private function number(StockLedgerEntry $e): string
    {
        [$table, $column] = self::NUMBER_OF[class_basename((string) $e->reference_type)];

        return $this->numbers[$table.$e->reference_id] ??= (string) (DB::table($table)->where('id', $e->reference_id)->value($column) ?? 'Open');
    }

    public function dashboard(Request $request, BranchContext $branches, FeatureService $features, ReorderService $reorder, JobPartsService $jobs): Response
    {
        $may = fn (string $r) => $request->user()->hasRouteAccess($r) && $features->routeOpen($r, $branches->forFeatures());
        $low = $reorder->belowReorder($branches->seen());
        $levels = StockLevel::seen()->where('qty_on_hand', '>', 0)->selectRaw('COUNT(DISTINCT part_id) as parts, SUM(qty_on_hand * average_cost) as v')->first();
        $tile = fn (string $label, $value, string $route, ?string $tone = null, string $type = 'number') => $may($route) ? compact('label', 'value', 'route', 'type') + ['tone' => $value > 0 ? $tone : null] : null;

        return Inertia::render('Overview', [
            'menu' => 'inventory',
            'tiles' => array_values(array_filter([
                $tile('Parts on the shelf', (int) $levels->parts, 'inventory.stock.index'),
                $request->user()->mayUse('see.cost') ? $tile('What they cost', round((float) $levels->v, 2), 'inventory.stock.index', null, 'money') : null,
                $tile('Running low', $low->count(), 'inventory.reorder.index', 'amber'),
                $tile('Below nothing', StockLevel::seen()->where('qty_on_hand', '<', 0)->count(), 'inventory.stock.index', 'red'),
                $tile('Travelling between branches', StockTransfer::seen()->where('status', 'dispatched')->count(), 'inventory.transfers.index'),
                $tile('Parts that jobs wait for', $may('workshop.parts.index') ? $jobs->queue($branches->seen())->count() : 0, 'workshop.parts.index', 'amber'),
            ])),
            'lists' => array_values(array_filter([
                $may('inventory.reorder.index') ? ['title' => 'Running low', 'empty' => 'Nothing is running low.', 'more' => ['label' => 'Order these', 'route' => 'inventory.reorder.index'],
                    'columns' => [ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('available', 'Free', 'number'), ListPage::col('reorder_point', 'Lowest number', 'number'), ListPage::col('coming', 'On its way', 'number'), ListPage::col('branch', 'Branch')],
                    'rows' => $low->take(10)->map(fn ($r) => ['id' => $r['stock_level_id'], 'part_number_id' => $r['part_id']] + $r)->values()] : null,
                $may('inventory.movements.index') ? ['title' => 'Last movements', 'empty' => 'Nothing moved yet.', 'more' => ['label' => 'All movements', 'route' => 'inventory.movements.index'],
                    'columns' => $this->columns(), 'rows' => $this->moves()->latest('id')->limit(10)->get()->map($this->move(...))] : null,
            ])),
        ]);
    }

    public function movements(Request $request, BranchContext $branches): Response|\Symfony\Component\HttpFoundation\Response
    {
        $type = $request->string('type')->toString();
        $way = $request->string('way')->toString();
        $moves = $this->moves()
            ->when(isset(self::SAY[$type]), fn ($q) => $q->where('transaction_type', $type))
            ->when($way === 'in', fn ($q) => $q->where('qty', '>', 0))
            ->when($way === 'out', fn ($q) => $q->where('qty', '<', 0))
            ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->integer('part_id'), fn ($q, $id) => $q->where('part_id', $id))
            ->when($request->integer('category_id') || $request->integer('brand_id'), fn ($q) => $q->whereIn('part_id', StockFilters::parts(Part::withTrashed(), $request)->select('parts.id')));
        $people = User::whereIn('id', StockLedgerEntry::seen()->whereNotNull('user_id')->select('user_id'))->orderBy('name')->get(['id', 'name']);
        $choices = $branches->choices();

        return ListPage::show($request, 'inventory', $this->columns(), $moves, [
            'map' => $this->move(...), 'searchable' => ['part.part_number', 'notes'], 'search' => 'Part number, name or reason…', 'date' => 'created_at', 'sort' => ['id' => 'desc'],
            'filters' => array_filter($request->only('type', 'way', 'user_id', 'part_id', 'category_id', 'brand_id', 'branch_id')),
            'picks' => [
                ...($choices->count() < 2 ? [] : [['key' => 'branch_id', 'label' => 'My branch', 'options' => $choices->map(fn ($b) => [$b['id'], $b['name']])->values()->all()]]),
                ['key' => 'type', 'label' => 'All kinds', 'options' => self::SAY],
                ['key' => 'way', 'label' => 'In and out', 'options' => [['in', 'Came in'], ['out', 'Went out']]],
                ['key' => 'user_id', 'label' => 'Everybody', 'options' => $people->map(fn ($u) => [$u->id, $u->name])->all()],
                ['key' => 'category_id', 'label' => 'All part types', 'options' => StockFilters::categories()],
                ['key' => 'brand_id', 'label' => 'All brands', 'options' => StockFilters::brands()],
            ],
            'empty' => 'Nothing moved yet.',
        ]);
    }

    private function columns(): array
    {
        return [ListPage::col('at', 'When', 'time'), ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('kind', 'What happened'), ListPage::col('paper', 'Document', link: '*'), ListPage::col('why', 'Reason or note'), ListPage::col('qty', 'How many', 'number'), ListPage::col('left', 'Left', 'number'), ListPage::col('unit_cost', 'Cost each', 'money'), ListPage::col('branch', 'Branch'), ListPage::col('by', 'Who')];
    }

    private function moves()
    {
        return StockLedgerEntry::seen()->with('part:id,part_number,description', 'branch:id,name', 'user:id,name');
    }

    private function move(StockLedgerEntry $e): array
    {
        $paper = self::PAPERS[class_basename((string) $e->reference_type)] ?? null;
        $paper = $paper === 'invoice' && $e->transaction_type === 'RETURN_IN' ? 'credit_note' : $paper;

        return ['id' => $e->id, 'at' => $e->created_at->toIso8601String(), 'part_number' => $e->part?->part_number, 'part_number_id' => $e->part_id, 'description' => $e->part?->description, 'kind' => self::SAY[$e->transaction_type] ?? Str::headline($e->transaction_type),
            'paper' => $paper ? $this->number($e) : null, 'why' => $e->notes, 'paper_id' => $e->reference_id, 'paper_type' => $paper, 'qty' => (float) $e->qty, 'left' => (float) $e->running_balance, 'unit_cost' => (float) $e->unit_cost, 'branch' => $e->branch?->name, 'by' => $e->user?->name];
    }
}
