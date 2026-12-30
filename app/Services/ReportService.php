<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\GlAccount;
use App\Models\JobCard;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Support\Books;
use App\Support\Keep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only analytics over the live ledger and sub-ledgers (Module 9).
 * Never caches — every figure is derived at query time so reports can't drift.
 */
class ReportService
{
    public function __construct(
        private readonly ArReceiptService $ar,
        private readonly ApPaymentService $ap,
        private readonly LedgerReportService $ledger,
    ) {}

    // ── 9.1 Executive dashboard ──────────────────────────────────────────

    public function kpis(int|array|null $branchId = null): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        $ageing = $this->ar->ageing($today);

        return [
            'today_sales' => $this->netSales($today, $today, $branchId),
            'mtd_sales' => $this->netSales($monthStart, $today, $branchId),
            'outstanding_ar' => $ageing['totals']['total'],
            'overdue_ar_60' => round($ageing['totals']['b60'] + $ageing['totals']['b90'], 2),
            'stock_value' => $this->stockValue($branchId)['total'],
            'open_jobs' => JobCard::whereNotIn('status', ['booked', ...JobCard::OVER])
                ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))->count(),
        ];
    }

    /** Net sales (invoices − credit notes) in a date range. */
    public function netSales(string $from, string $to, int|array|null $branchId = null): float
    {
        $sum = fn (string $type) => (float) SalesDocument::where('document_type', $type)->where('status', 'posted')
            ->fromDay('document_date', $from)->untilDay('document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->when(app(Companies::class)->together($branchId), fn ($q) => $q->whereNotIn('customer_id', Customer::whereNotNull('sister_company_id')->select('id')))
            ->sum(DB::raw('total_incl - deposits_total')); // an exchange deposit is held, not sold

        return round($sum('invoice') - $sum('credit_note'), 2);
    }

    /** 12-month sales trend: this year vs last year, by calendar month. */
    public function salesTrend(int|array|null $branchId = null): array
    {
        $year = (int) now()->year;
        $rows = [];
        for ($m = 1; $m <= 12; $m++) {
            $label = Carbon::create($year, $m, 1)->format('M');
            $rows[] = [
                'month' => $label,
                'this_year' => $this->monthSales($year, $m, $branchId),
                'last_year' => $this->monthSales($year - 1, $m, $branchId),
            ];
        }

        return $rows;
    }

    private function monthSales(int $year, int $month, int|array|null $branchId): float
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();

        return $this->netSales($start->toDateString(), $start->copy()->endOfMonth()->toDateString(), $branchId);
    }

    /** AR ageing profile for the dashboard chart. */
    public function arAgeingProfile(): array
    {
        $t = $this->ar->ageing(now()->toDateString())['totals'];

        return [
            ['bucket' => 'Current', 'value' => $t['current']],
            ['bucket' => '30', 'value' => $t['b30']],
            ['bucket' => '60', 'value' => $t['b60']],
            ['bucket' => '90+', 'value' => $t['b90']],
        ];
    }

    // ── Sales analytics (9.2) ────────────────────────────────────────────

    public function topPartsByValue(string $from, string $to, int $limit = 10, int|array|null $branchId = null): array
    {
        return DB::table('sales_document_lines as l')
            ->join('sales_documents as d', 'd.id', '=', 'l.document_id')
            ->join('parts as p', 'p.id', '=', 'l.part_id')
            ->where('d.document_type', 'invoice')->where('d.status', 'posted')
            ->where('l.line_type', 'part')
            ->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('d.branch_id', (array) $branchId))
            ->groupBy('p.id', 'p.part_number', 'p.description')
            ->selectRaw('p.id as part_id, p.part_number, p.description, SUM(l.line_total_excl) as revenue, SUM(l.qty) as qty')
            ->orderByDesc('revenue')->limit($limit)->get()
            ->map(fn ($r) => ['part_id' => (int) $r->part_id, 'part_number' => $r->part_number, 'description' => $r->description,
                'revenue' => round((float) $r->revenue, 2), 'qty' => (float) $r->qty])->all();
    }

    public function salesByCategory(string $from, string $to, int|array|null $branchId = null): array
    {
        return DB::table('sales_document_lines as l')
            ->join('sales_documents as d', 'd.id', '=', 'l.document_id')
            ->join('parts as p', 'p.id', '=', 'l.part_id')
            ->leftJoin('part_categories as c', 'c.id', '=', 'p.category_id')
            ->where('d.document_type', 'invoice')->where('d.status', 'posted')
            ->where('l.line_type', 'part')
            ->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('d.branch_id', (array) $branchId))
            ->groupBy('c.id', 'c.name')
            ->selectRaw('c.id as category_id, COALESCE(c.name, \'Uncategorised\') as category, SUM(l.line_total_excl) as revenue')
            ->orderByDesc('revenue')->get()
            ->map(fn ($r) => ['category_id' => $r->category_id !== null ? (int) $r->category_id : null,
                'category' => $r->category, 'revenue' => round((float) $r->revenue, 2)])->all();
    }

    public function salesSummary(string $from, string $to, int|array|null $branchId = null): array
    {
        $invoices = SalesDocument::where('document_type', 'invoice')->where('status', 'posted')
            ->fromDay('document_date', $from)->untilDay('document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId));

        $count = (clone $invoices)->count();
        $gross = (float) (clone $invoices)->sum(DB::raw('total_incl - deposits_total'));
        $vat = (float) (clone $invoices)->sum('vat_amount');

        $byMethod = DB::table('sales_payments as sp')
            ->join('sales_documents as d', 'd.id', '=', 'sp.document_id')
            ->where('d.document_type', 'invoice')->where('d.status', 'posted')
            ->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('d.branch_id', (array) $branchId))
            ->groupBy('sp.method')
            ->selectRaw('sp.method, SUM(sp.amount) as total')->get()
            ->map(fn ($r) => ['method' => $r->method, 'total' => round((float) $r->total, 2)])->all();

        return [
            'count' => $count,
            'gross' => round($gross, 2),
            'vat' => round($vat, 2),
            'net_of_vat' => round($gross - $vat, 2),
            'atv' => $count > 0 ? round($gross / $count, 2) : 0.0,
            'by_method' => $byMethod,
            'top_parts' => $this->topPartsByValue($from, $to, 5, $branchId),
        ];
    }

    public function salesByCustomer(string $from, string $to, int $limit = 20, int|array|null $branchId = null): array
    {
        return DB::table('sales_documents as d')
            ->join('customers as c', 'c.id', '=', 'd.customer_id')
            ->where('d.document_type', 'invoice')->where('d.status', 'posted')
            ->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('d.branch_id', (array) $branchId))
            ->groupBy('c.id', 'c.name')
            ->selectRaw('c.id, c.name, COUNT(*) as invoices, SUM(d.total_incl - d.deposits_total) as spend')
            ->orderByDesc('spend')->limit($limit)->get()
            ->map(fn ($r) => ['customer_id' => $r->id, 'customer' => $r->name,
                'invoices' => (int) $r->invoices, 'spend' => round((float) $r->spend, 2)])->all();
    }

    /**
     * Kits sold, what they left over, and the parts sellers put in instead.
     *
     * @return array{kits:list<array>,swapped:list<array>}
     */
    public function kits(string $from, string $to, int|array|null $branchId = null): array
    {
        $lines = fn () => DB::table('sales_document_lines as l')
            ->join('sales_documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.document_type', 'invoice')->where('d.status', 'posted')->whereNotNull('l.kit_ref')
            ->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)
            ->when($branchId, fn ($q) => $q->whereIn('d.branch_id', (array) $branchId));
        // What came back is taken off, in the share of the line that came back.
        $kept = 'CASE WHEN l.qty > 0 THEN (l.qty - l.qty_credited) / l.qty ELSE 1 END';

        return [
            'kits' => $lines()->groupBy('l.kit_id', 'l.kit_name')
                ->selectRaw("l.kit_id, l.kit_name, COUNT(DISTINCT l.kit_ref) as times, SUM(l.line_total_excl * {$kept}) as sales, SUM(l.unit_cost * (l.qty - l.qty_credited)) as cost")
                ->orderByDesc('sales')->limit(20)->get()
                ->map(fn ($r) => ['kit_id' => $r->kit_id, 'name' => $r->kit_name, 'times' => (int) $r->times, 'sales' => round((float) $r->sales, 2),
                    'profit' => round((float) $r->sales - (float) $r->cost, 2)])->all(),
            'swapped' => $lines()->join('parts as p', 'p.id', '=', 'l.part_id')->where('l.kit_swapped', true)->groupBy('p.id', 'p.part_number', 'l.kit_name')
                ->selectRaw('p.id, p.part_number, l.kit_name, COUNT(*) as times')->orderByDesc('times')->limit(10)->get()
                ->map(fn ($r) => ['part_id' => $r->id, 'part_number' => $r->part_number, 'kit' => $r->kit_name, 'times' => (int) $r->times])->all(),
        ];
    }

    // ── Inventory analytics (9.3) ────────────────────────────────────────

    public function stockValue(int|array|null $branchId = null): array
    {
        $total = app(OpeningBalanceService::class)->stockValue($branchId);
        $acc = GlAccount::where('account_code', Books::STOCK)->first();
        $gl = $acc ? $this->ledger->balancesByAccount(null, now()->toDateString(), null, [$acc->id])[$acc->id] ?? null : null;
        $glInventory = $gl ? round($gl['debit'] - $gl['credit'], 2) : null;

        // The books are for the whole business and include goods on their way between branches.
        $owned = $total + ($branchId ? 0 : app(OpeningBalanceService::class)->onTheWayValue());

        return ['total' => $total, 'gl_1310' => $glInventory, 'reconciled' => $glInventory !== null && round(abs($glInventory - $owned), 2) <= app(OpeningBalanceService::class)->rounding()];
    }

    public function stockOnHand(int|array|null $branchId = null, ?string $filter = null): array
    {
        return StockLevel::with('part:id,part_number,description', 'branch:id,name')
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->when($filter === 'below_reorder', fn ($q) => $q->whereColumn('qty_on_hand', '<=', 'reorder_point')->where('reorder_point', '>', 0))
            ->when($filter === 'out', fn ($q) => $q->where('qty_on_hand', '<=', 0))
            ->when($filter === 'negative', fn ($q) => $q->where('qty_on_hand', '<', 0))
            ->orderByDesc(DB::raw('qty_on_hand * average_cost'))
            ->limit(300)->get()
            ->map(fn (StockLevel $s) => [
                'part_id' => $s->part_id,
                'part_number' => $s->part?->part_number,
                'description' => $s->part?->description,
                'branch_id' => $s->branch_id,
                'branch' => $s->branch?->name,
                'on_hand' => (float) $s->qty_on_hand,
                'reserved' => (float) $s->qty_reserved,
                'available' => round((float) $s->qty_on_hand - (float) $s->qty_reserved, 2),
                'avco' => (float) $s->average_cost,
                'value' => round((float) $s->qty_on_hand * (float) $s->average_cost, 2),
                'reorder_point' => (float) $s->reorder_point,
                'below_reorder' => $s->reorder_point > 0 && $s->qty_on_hand <= $s->reorder_point,
            ])->all();
    }

    public function stockAgeing(int|array|null $branchId = null): array
    {
        $since = fn (int $days) => now()->subDays($days)->toDateTimeString();
        $bracket = "CASE WHEN last_movement_at IS NULL THEN 'no_movement' WHEN last_movement_at >= ? THEN '0-30' WHEN last_movement_at >= ? THEN '31-60' WHEN last_movement_at >= ? THEN '61-90' WHEN last_movement_at >= ? THEN '91-180' ELSE '180+' END";
        $values = StockLevel::when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))->where('qty_on_hand', '>', 0)->toBase()
            ->selectRaw("{$bracket} as bracket, SUM(qty_on_hand * average_cost) as value", array_map($since, [30, 60, 90, 180]))->groupBy('bracket')->pluck('value', 'bracket');

        return array_map(fn ($k) => ['bracket' => $k, 'value' => round((float) ($values[$k] ?? 0), 2)], ['0-30', '31-60', '61-90', '91-180', '180+', 'no_movement']);
    }

    /** Money that stands on the shelf: parts that did not move for so many days (Settings > Inventory). The dearest first. */
    public function notMoving(int|array|null $branchId = null, int $limit = 25): array
    {
        $days = (int) app(SettingsService::class)->get('inventory.dead_stock_days');
        $levels = StockLevel::when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))->where('qty_on_hand', '>', 0)
            ->where(fn ($q) => $q->whereNull('last_movement_at')->orWhere('last_movement_at', '<', now()->subDays($days)));

        return [
            'days' => $days,
            'count' => (clone $levels)->count(),
            'value' => round((float) (clone $levels)->sum(DB::raw('qty_on_hand * average_cost')), 2),
            'rows' => $levels->with('part:id,part_number,description', 'branch:id,name')->orderByRaw('qty_on_hand * average_cost DESC')->limit($limit)->get()
                ->map(fn (StockLevel $s) => ['part_id' => $s->part_id, 'part_number' => $s->part?->part_number, 'description' => $s->part?->description, 'branch' => $s->branch?->name,
                    'on_hand' => (float) $s->qty_on_hand, 'value' => round((float) $s->qty_on_hand * (float) $s->average_cost, 2), 'last' => $s->last_movement_at?->toDateString()])->all(),
        ];
    }

    // ── Customer analytics (9.5) ─────────────────────────────────────────

    public function topCustomers(string $from, string $to, int $limit = 15, int|array|null $branchId = null): array
    {
        return $this->salesByCustomer($from, $to, $limit, $branchId);
    }

    public function dormantCustomers(int $days): array
    {
        return Keep::ifSlow("customers.dormant.{$days}", 3600, fn () => $this->findDormant($days));
    }

    private function findDormant(int $days): array
    {
        $cutoff = now()->subDays($days)->toDateString();

        return Customer::where('is_walk_in', false)->active()
            ->whereDoesntHave('documents', fn ($q) => $q
                ->where('document_type', 'invoice')->where('status', 'posted')
                ->fromDay('document_date', $cutoff))
            ->whereHas('documents', fn ($q) => $q->where('document_type', 'invoice')->where('status', 'posted'))
            ->orderBy('name')->limit(200)->get(['id', 'name', 'customer_number', 'phone'])
            ->map(fn (Customer $c) => [
                'customer_id' => $c->id, 'customer' => $c->name,
                'customer_number' => $c->customer_number, 'phone' => $c->phone,
                'last_invoice' => optional($c->documents()->where('document_type', 'invoice')->where('status', 'posted')->max('document_date'))
                    ? Carbon::parse($c->documents()->where('document_type', 'invoice')->where('status', 'posted')->max('document_date'))->toDateString()
                    : null,
            ])->all();
    }

    public function creditReview(): array
    {
        $balances = Customer::balances();

        return Customer::where('is_walk_in', false)->where('credit_limit', '>', 0)
            // Whoever owes nothing and is not on hold does not belong here: do not even read them.
            ->when(count($balances) < 20_000, fn ($q) => $q->where(fn ($x) => $x->where('on_hold', true)->orWhereIntegerInRaw('id', array_keys(array_filter($balances, fn ($n) => $n > 0)))))
            ->get(['id', 'name', 'credit_limit', 'on_hold'])
            ->map(function (Customer $c) use ($balances) {
                $balance = $balances[$c->id] ?? 0.0;

                return [
                    'customer_id' => $c->id, 'customer' => $c->name,
                    'credit_limit' => (float) $c->credit_limit, 'balance' => $balance,
                    'utilisation' => round($balance / (float) $c->credit_limit * 100, 1), 'on_hold' => $c->on_hold,
                ];
            })
            ->filter(fn ($r) => $r['utilisation'] >= 80 || $r['on_hold'])
            ->sortByDesc('utilisation')->values()->all();
    }

    // ── Supplier analytics (9.6) ─────────────────────────────────────────

    public function supplierSpend(string $from, string $to, int|array|null $branchId = null): array
    {
        return DB::table('supplier_invoices as si')
            ->join('suppliers as s', 's.id', '=', 'si.supplier_id')
            ->where('si.status', 'posted')
            ->when($branchId, fn ($q) => $q->whereIn('si.grn_id', DB::table('goods_received_notes')->whereIn('branch_id', (array) $branchId)->select('id')))
            ->fromDay('si.invoice_date', $from)->untilDay('si.invoice_date', $to)
            ->groupBy('s.id', 's.name')
            ->selectRaw('s.id, s.name, COUNT(*) as invoices, SUM(si.total) as spend')
            ->orderByDesc('spend')->get()
            ->map(fn ($r) => ['supplier_id' => $r->id, 'supplier' => $r->name,
                'invoices' => (int) $r->invoices, 'spend' => round((float) $r->spend, 2)])->all();
    }

    public function openPurchaseOrders(int|array|null $branchId = null): array
    {
        return PurchaseOrder::with('supplier:id,name', 'branch:id,name')
            ->whereIn('status', ['submitted', 'confirmed', 'partial'])
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->orderBy('expected_date')->get()
            ->map(fn (PurchaseOrder $po) => [
                'id' => $po->id, 'po_number' => $po->po_number,
                'supplier_id' => $po->supplier_id, 'supplier' => $po->supplier?->name,
                'branch_id' => $po->branch_id, 'branch' => $po->branch?->name,
                'order_date' => $po->order_date->toDateString(),
                'expected_date' => $po->expected_date?->toDateString(),
                'total' => (float) $po->total, 'status' => $po->status,
                'overdue' => $po->expected_date !== null && $po->expected_date->isPast(),
            ])->all();
    }

    // ── Workshop analytics (9.7) ─────────────────────────────────────────

    public function workshopProductivity(string $from, string $to, int|array|null $branchId = null): array
    {
        $base = JobCard::when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId));

        $opened = (clone $base)->whereNotIn('status', ['booked', 'no_show'])->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->count();
        $completed = (clone $base)->whereNotNull('completed_at')->whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59'])->count();
        $invoicedJobs = (clone $base)->where('status', 'invoiced')->whereNotNull('invoiced_at')
            ->whereBetween('invoiced_at', [$from.' 00:00:00', $to.' 23:59:59'])->with('invoice')->get();

        $revenue = round($invoicedJobs->sum(fn (JobCard $j) => (float) ($j->invoice?->total_incl ?? 0)), 2);

        return [
            'opened' => $opened,
            'completed' => $completed,
            'invoiced' => $invoicedJobs->count(),
            'revenue' => $revenue,
            'avg_job_value' => $invoicedJobs->count() > 0 ? round($revenue / $invoicedJobs->count(), 2) : 0.0,
        ];
    }

    public function jobProfitability(string $from, string $to, int|array|null $branchId = null): array
    {
        return JobCard::with('labours', 'parts', 'timeLogs.technician:id,cost_rate', 'customer:id,name', 'technician:id,name', 'invoice:id,document_number')
            ->where('status', 'invoiced')
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->whereBetween('invoiced_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->latest('invoiced_at')->limit(200)->get()
            ->map(fn (JobCard $j) => [
                'job_id' => $j->id, 'job_number' => $j->job_number,
                'customer_id' => $j->customer_id, 'customer' => $j->customer?->name,
                'technician_id' => $j->technician_id, 'technician' => $j->technician?->name,
                'invoice_id' => $j->sales_document_id, 'invoice_number' => $j->invoice?->document_number,
                'cost' => $j->totalCost(), 'billed' => $j->totalBilled(), 'margin_pct' => $j->marginPct(),
            ])->all();
    }
}
