<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\StockOverviewController;
use App\Models\CustomerReceipt;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\JobCardPart;
use App\Models\SalesDocument;
use App\Models\StockAdjustmentLine;
use App\Models\Technician;
use App\Models\WarrantyClaim;
use App\Services\BranchContext;
use App\Services\ClockingService;
use App\Services\OpenInvoices;
use App\Services\ReorderService;
use App\Services\ReportService;
use App\Services\TargetService;
use App\Services\WeOweService;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports that are one list with totals. Every figure comes from what really happened: posted invoices,
 * parts that left the shelf, finished jobs. Quotations and work nobody agreed to are never in them.
 */
class ReportListController extends Controller
{
    private const DONE = ['completed', 'invoiced', 'closed'];

    // ── Sales ────────────────────────────────────────────────────────────

    public function sales(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $base = SalesDocument::seen()->where('document_type', 'invoice')->where('status', 'posted')->fromDay('document_date', $from)->untilDay('document_date', $to);
        $sum = (clone $base)->toBase()->selectRaw('COUNT(*) as n, SUM(total_incl - deposits_total) as v, SUM(vat_amount) as vat')->first();

        return $this->show($request, [$from, $to], [
            ListPage::col('date', 'Day', 'date', sort: 'document_date'), ListPage::col('invoice_number', 'Invoice', link: 'invoice', sort: 'document_number'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('seller', 'Sold by'), ListPage::col('vat', 'VAT', 'money'), ListPage::col('total', 'Total', 'money', sort: 'total_incl'),
        ], $base->with('customer:id,name', 'salesperson:id,name'), [
            'map' => fn (SalesDocument $d) => ['id' => $d->id, 'date' => $d->document_date->toDateString(), 'invoice_number' => $d->document_number, 'invoice_number_id' => $d->id, 'customer' => $d->customer?->name, 'customer_id' => $d->customer_id, 'seller' => $d->salesperson?->name, 'vat' => (float) $d->vat_amount, 'total' => round((float) $d->total_incl - (float) $d->deposits_total, 2)],
            'searchable' => ['document_number', 'customer.name'], 'search' => 'Invoice or customer…', 'sort' => ['document_date' => 'desc', 'id' => 'desc'],
            'tiles' => [$this->tile('Invoices', (int) $sum->n), $this->tile('Sold, with VAT', (float) $sum->v, 'money'), $this->tile('VAT in it', (float) $sum->vat, 'money')], 'note' => 'Goods brought back are not taken off here. They are on Sales Performance.',
        ]);
    }

    public function customers(Request $request, ReportService $reports): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $rows = collect($reports->salesByCustomer($from, $to, 1000, $this->branch()));

        return $this->show($request, [$from, $to], [ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('invoices', 'Invoices', 'number'), ListPage::col('spend', 'Bought, with VAT', 'money'), ListPage::col('share', 'Part of all', 'percent')],
            $rows->map(fn ($r) => $r + ['id' => $r['customer_id'], 'share' => $rows->sum('spend') > 0 ? round($r['spend'] / $rows->sum('spend') * 100, 1) : 0]), ['tiles' => [$this->tile('Customers', $rows->count()), $this->tile('Bought together', $rows->sum('spend'), 'money')]]);
    }

    // ── Buying and stock ─────────────────────────────────────────────────

    public function purchases(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $rows = DB::table('grn_lines as l')->join('goods_received_notes as g', 'g.id', '=', 'l.grn_id')->join('parts as p', 'p.id', '=', 'l.part_id')->join('suppliers as s', 's.id', '=', 'g.supplier_id')->where('g.status', 'posted')
            ->fromDay('g.received_date', $from)->untilDay('g.received_date', $to)->when($this->branch(), fn ($q, $b) => $q->whereIn('g.branch_id', (array) $b))
            ->groupBy('p.id', 'p.part_number', 'p.description', 's.id', 's.name')->selectRaw('p.id as part, p.part_number, p.description, s.id as supplier_id, s.name as supplier, SUM(l.qty_received - l.qty_rejected) as qty, SUM((l.qty_received - l.qty_rejected) * l.unit_cost) as total')->orderByDesc('total')->limit(1000)->get();

        return $this->show($request, [$from, $to], [ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('supplier', 'Supplier', link: 'supplier'), ListPage::col('qty', 'Came in', 'number'), ListPage::col('average_cost', 'Cost each, average', 'money'), ListPage::col('total_cost', 'Cost together', 'money')],
            $rows->map(fn ($r) => ['id' => "{$r->part}-{$r->supplier_id}", 'part_number' => $r->part_number, 'part_number_id' => $r->part, 'description' => $r->description, 'supplier' => $r->supplier, 'supplier_id' => $r->supplier_id, 'qty' => (float) $r->qty, 'average_cost' => (float) $r->qty > 0 ? round($r->total / $r->qty, 2) : 0.0, 'total_cost' => round((float) $r->total, 2)]));
    }

    public function movements(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $rows = DB::table('stock_ledger')->fromDay('created_at', $from)->untilDay('created_at', $to)->when($this->branch(), fn ($q, $b) => $q->whereIn('branch_id', (array) $b))
            ->groupBy('transaction_type')->selectRaw('transaction_type as t, COUNT(*) as n, SUM(CASE WHEN qty > 0 THEN qty ELSE 0 END) as came, SUM(CASE WHEN qty < 0 THEN -qty ELSE 0 END) as gone, SUM(qty * unit_cost) as v')->get();

        return $this->show($request, [$from, $to], [ListPage::col('kind', 'What happened'), ListPage::col('times', 'Times', 'number'), ListPage::col('came', 'Came in', 'number'), ListPage::col('gone', 'Went out', 'number'), ListPage::col('value', 'Value at cost', 'money')],
            $rows->map(fn ($r) => ['id' => $r->t, 'kind' => StockOverviewController::SAY[$r->t] ?? Str::headline($r->t), 'times' => (int) $r->n, 'came' => (float) $r->came, 'gone' => (float) $r->gone, 'value' => round((float) $r->v, 2)])->sortBy('kind')->values(), ['note' => 'Each single movement is under Stock, Stock Movements.']);
    }

    public function adjustments(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);

        return $this->show($request, [$from, $to], [
            ListPage::col('date', 'Day', 'date'), ListPage::col('adjustment_number', 'Correction', link: 'adjustment'), ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('qty', 'Up or down', 'number'), ListPage::col('value', 'Value at cost', 'money'), ListPage::col('reason', 'Reason'), ListPage::col('by', 'Who'),
        ], StockAdjustmentLine::whereHas('adjustment', fn ($q) => $q->seen()->where('status', 'posted')->fromDay('posted_at', $from)->untilDay('posted_at', $to))->with('adjustment.createdBy:id,name', 'part:id,part_number,description'), [
            'map' => function (StockAdjustmentLine $l) {
                $qty = (float) $l->qty * ($l->direction === 'out' ? -1 : 1);

                return ['id' => $l->id, 'date' => $l->adjustment->posted_at?->toDateString(), 'adjustment_number' => $l->adjustment->adjustment_number, 'adjustment_number_id' => $l->adjustment_id, 'part_number' => $l->part?->part_number, 'part_number_id' => $l->part_id, 'description' => $l->part?->description,
                    'qty' => $qty, 'value' => round($qty * (float) $l->unit_cost, 2), 'reason' => Str::ucfirst(str_replace('_', ' ', (string) $l->adjustment->reason_code)), 'by' => $l->adjustment->createdBy?->name];
            },
            'searchable' => ['part.part_number', 'adjustment.adjustment_number'], 'search' => 'Part or number…',
        ]);
    }

    public function low(Request $request, ReorderService $reorder): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'reports', [ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('branch', 'Branch'), ListPage::col('available', 'Free', 'number'), ListPage::col('reorder_point', 'Lowest number', 'number'), ListPage::col('coming', 'On its way', 'number'), ListPage::col('suggested_qty', 'Suggested order', 'number')],
            $reorder->belowReorder($this->branch())->map(fn ($r) => $r + ['id' => $r['stock_level_id'], 'part_number_id' => $r['part_id']])->values(), ['empty' => 'Nothing is running low. Only parts with a lowest number are watched.']);
    }

    public function consumption(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        // What came back, to the counter or from a job, is taken off again.
        $rows = DB::table('stock_ledger as l')->join('parts as p', 'p.id', '=', 'l.part_id')->whereIn('l.transaction_type', ['SALE', 'JOB_CARD_OUT', 'RETURN_IN'])->fromDay('l.created_at', $from)->untilDay('l.created_at', $to)->when($this->branch(), fn ($q, $b) => $q->whereIn('l.branch_id', (array) $b))
            ->groupBy('p.id', 'p.part_number', 'p.description')->selectRaw("p.id, p.part_number, p.description, SUM(CASE WHEN l.transaction_type = 'SALE' THEN -l.qty ELSE 0 END) as sold, SUM(CASE WHEN l.transaction_type = 'JOB_CARD_OUT' THEN -l.qty ELSE 0 END) as jobs, SUM(CASE WHEN l.transaction_type = 'RETURN_IN' THEN l.qty ELSE 0 END) as back, SUM(-l.qty) as net, SUM(-l.qty * l.unit_cost) as v")->orderByDesc('net')->limit(1000)->get();

        return $this->show($request, [$from, $to], [ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('sold', 'Sold', 'number'), ListPage::col('jobs', 'Used on jobs', 'number'), ListPage::col('back', 'Came back', 'number'), ListPage::col('net', 'Used together', 'number'), ListPage::col('value', 'Value at cost', 'money')],
            $rows->map(fn ($r) => ['id' => $r->id, 'part_number' => $r->part_number, 'part_number_id' => $r->id, 'description' => $r->description, 'sold' => (float) $r->sold, 'jobs' => (float) $r->jobs, 'back' => (float) $r->back, 'net' => (float) $r->net, 'value' => round((float) $r->v, 2)]));
    }

    // ── Workshop ─────────────────────────────────────────────────────────

    public function register(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);

        return $this->show($request, [$from, $to], [
            ListPage::col('opened', 'Opened', 'date', sort: 'created_at'), ListPage::col('job_number', 'Job', link: 'job', sort: 'job_number'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('fault', 'What for'), ListPage::col('technician', 'Technician', link: 'technician'), ListPage::col('finished', 'Finished', 'date', sort: 'completed_at'),
            ListPage::col('invoice_number', 'Invoice', link: 'invoice'), ListPage::col('total', 'Invoiced', 'money'), ListPage::col('status', 'Status', 'status'),
        ], JobCard::seen()->fromDay('created_at', $from)->untilDay('created_at', $to)->with('vehicle:id,registration', 'customer:id,name', 'technician:id,name', 'invoice:id,document_number,total_incl'), [
            'map' => fn (JobCard $j) => $this->job($j) + ['opened' => $j->created_at->toDateString(), 'fault' => $j->reported_fault, 'finished' => $j->completed_at?->toDateString(), 'invoice_number' => $j->invoice?->document_number, 'invoice_number_id' => $j->sales_document_id, 'total' => $j->invoice ? (float) $j->invoice->total_incl : null, 'status' => $j->status],
            'searchable' => ['job_number', 'vehicle.registration', 'customer.name'], 'search' => 'Job, plate or customer…',
        ]);
    }

    public function status(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $rows = JobCard::seen()->fromDay('created_at', $from)->untilDay('created_at', $to)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as n, MIN(created_at) as first')->get()->keyBy('status');
        $all = $rows->sum('n');

        return $this->show($request, [$from, $to], [ListPage::col('status', 'Status', 'status'), ListPage::col('jobs', 'Jobs', 'number'), ListPage::col('share', 'Part of all', 'percent'), ListPage::col('oldest', 'Oldest opened', 'date')],
            collect(array_keys(JobCard::FLOW))->merge($rows->keys())->unique()->filter(fn ($s) => $rows->has($s))->map(fn ($s) => ['id' => $s, 'status' => $s, 'jobs' => (int) $rows[$s]->n, 'share' => round($rows[$s]->n / $all * 100, 1), 'oldest' => substr((string) $rows[$s]->first, 0, 10),
                'actions' => $request->user()->hasRouteAccess('workshop.jobs.index') ? [['label' => 'Show', 'href' => route('workshop.jobs.index', ['status' => $s])]] : []])->values(), ['tiles' => [$this->tile('Jobs opened', $all)]]);
    }

    public function revenue(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $rows = DB::table('job_cards as j')->join('sales_documents as d', 'd.id', '=', 'j.sales_document_id')->join('sales_document_lines as l', 'l.document_id', '=', 'd.id')->where('d.status', 'posted')->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)
            ->when($this->branch(), fn ($q, $b) => $q->whereIn('j.branch_id', (array) $b))->groupBy('d.document_date')
            ->selectRaw("d.document_date as day, COUNT(DISTINCT j.id) as jobs, SUM(CASE WHEN l.line_type = 'labour' THEN l.line_total_excl ELSE 0 END) as labour, SUM(CASE WHEN l.line_type = 'labour' THEN 0 ELSE l.line_total_excl END) as parts")->orderBy('day')->get()
            ->map(fn ($r) => ['id' => $r->day, 'date' => substr((string) $r->day, 0, 10), 'jobs' => (int) $r->jobs, 'labour' => round((float) $r->labour, 2), 'parts' => round((float) $r->parts, 2), 'together' => round((float) $r->labour + (float) $r->parts, 2)]);

        return $this->show($request, [$from, $to], [ListPage::col('date', 'Day', 'date'), ListPage::col('jobs', 'Jobs invoiced', 'number'), ListPage::col('labour', 'Labour', 'money'), ListPage::col('parts', 'Parts and the rest', 'money'), ListPage::col('together', 'Together, without VAT', 'money')], $rows,
            ['tiles' => [$this->tile('Jobs invoiced', $rows->sum('jobs')), $this->tile('Labour', $rows->sum('labour'), 'money'), $this->tile('Parts and the rest', $rows->sum('parts'), 'money'), $this->tile('Together, without VAT', $rows->sum('together'), 'money')]]);
    }

    public function technicians(Request $request, TargetService $targets): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $done = JobCard::seen()->whereIn('status', self::DONE)->fromDay('completed_at', $from)->untilDay('completed_at', $to)->whereNotNull('technician_id')->toBase()->groupBy('technician_id')
            ->selectRaw('technician_id, COUNT(*) as n, SUM(CASE WHEN promised_at IS NOT NULL THEN 1 ELSE 0 END) as promised, SUM(CASE WHEN promised_at IS NOT NULL AND completed_at <= promised_at THEN 1 ELSE 0 END) as in_time')->get()->keyBy('technician_id');
        $sold = collect($targets->rows($from, $to, $this->branch()))->keyBy('id');

        return $this->show($request, [$from, $to], [ListPage::col('technician', 'Technician', link: 'technician'), ListPage::col('jobs', 'Jobs finished', 'number'), ListPage::col('in_time', 'Ready when promised', 'percent'), ListPage::col('hours', 'Hours sold', 'number'), ListPage::col('labour', 'Labour sold', 'money'), ListPage::col('comebacks', 'Came back', 'number')],
            Technician::seen()->orderBy('name')->get(['id', 'name', 'branch_id'])->filter(fn ($t) => $done->has($t->id) || $sold->has($t->id))->map(fn (Technician $t) => ['id' => $t->id, 'technician' => $t->name, 'technician_id' => $t->id, 'jobs' => (int) ($done[$t->id]->n ?? 0),
                'in_time' => ($done[$t->id]->promised ?? 0) > 0 ? round($done[$t->id]->in_time / $done[$t->id]->promised * 100) : null, 'hours' => $sold[$t->id]['hours'] ?? 0.0, 'labour' => $sold[$t->id]['labour'] ?? 0.0, 'comebacks' => $sold[$t->id]['comebacks'] ?? 0])->values(),
            ['note' => 'A car that came back counts for whoever did the first job. Work done free of charge is not in the hours sold.']);
    }

    public function utilisation(Request $request, ClockingService $clock): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);

        return $this->show($request, [$from, $to], [ListPage::col('name', 'Technician', link: 'technician'), ListPage::col('at_work', 'Hours at work', 'number'), ListPage::col('on_jobs', 'Hours on jobs', 'number'), ListPage::col('use_of_time', 'Time used', 'percent'), ListPage::col('sold', 'Hours sold', 'number'), ListPage::col('efficiency', 'Sold for each hour worked', 'percent')],
            collect($clock->figures($from, $to, $this->branch()))->map(fn ($r) => $r + ['name_id' => $r['id']]), ['empty' => 'No hours in these days. They come from the clock on My Jobs.', 'note' => 'Above 100% sold: faster than the time on the price list.']);
    }

    public function jobParts(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $base = JobCardPart::where('status', 'issued')->fromDay('issued_at', $from)->untilDay('issued_at', $to)->whereHas('jobCard', fn ($q) => $q->seen());
        $sum = (clone $base)->toBase()->selectRaw('SUM(qty) as n, SUM(qty * unit_cost) as v')->first();

        return $this->show($request, [$from, $to], [ListPage::col('date', 'Day', 'date', sort: 'issued_at'), ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('qty', 'How many', 'number'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('cost', 'Cost', 'money'), ListPage::col('charged', 'Charged, without VAT', 'money')],
            $base->with('part:id,part_number', 'jobCard.vehicle:id,registration', 'jobCard.customer:id,name', 'jobCard.technician:id,name'), ['map' => fn (JobCardPart $p) => ['id' => $p->id] + $this->job($p->jobCard) + ['date' => $p->issued_at?->toDateString(), 'part_number' => $p->part?->part_number, 'part_number_id' => $p->part_id, 'description' => $p->description, 'qty' => (float) $p->qty, 'cost' => round((float) $p->qty * (float) $p->unit_cost, 2),
                'charged' => $p->is_warranty || $p->jobCard->no_charge_reason ? 0.0 : $p->charged()], 'searchable' => ['description', 'part.part_number', 'jobCard.job_number'], 'search' => 'Part or job…', 'sort' => ['issued_at' => 'desc'],
                'tiles' => array_values(array_filter([$this->tile('Parts used', (float) $sum->n), $request->user()->mayUse('see.cost') ? $this->tile('What they cost', (float) $sum->v, 'money') : null]))]);
    }

    public function outsourced(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);

        return $this->show($request, [$from, $to], [ListPage::col('date', 'Day', 'date'), ListPage::col('provider', 'Who did it', link: 'supplier'), ListPage::col('description', 'What'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('cost', 'Cost', 'money'), ListPage::col('charged', 'Charged, without VAT', 'money'), ListPage::col('bill', 'Their bill', link: 'expense')],
            JobCardLabour::whereNotNull('outside_by')->where('approved', true)->fromDay('created_at', $from)->untilDay('created_at', $to)->whereHas('jobCard', fn ($q) => $q->seen()->where('status', '!=', 'cancelled'))->with('jobCard.vehicle:id,registration', 'jobCard.customer:id,name', 'jobCard.technician:id,name', 'expense'), [
                'map' => fn (JobCardLabour $l) => ['id' => $l->id] + $this->job($l->jobCard) + ['date' => $l->created_at->toDateString(), 'provider' => $l->outside_by, 'provider_id' => $l->supplier_id, 'description' => $l->description, 'cost' => (float) $l->cost, 'charged' => $l->jobCard->no_charge_reason ? 0.0 : (float) $l->line_total, 'bill' => $l->billCame() ? $l->expense->expense_number : null, 'bill_id' => $l->billCame() ? $l->expense_id : null],
                'searchable' => ['outside_by', 'description', 'jobCard.job_number'], 'search' => 'Business, work or job…']);
    }

    public function vehicles(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $rows = JobCard::seen()->whereIn('job_cards.status', self::DONE)->whereNotNull('job_cards.vehicle_id')->fromDay('completed_at', $from)->untilDay('completed_at', $to)->toBase()->leftJoin('sales_documents as d', 'd.id', '=', 'job_cards.sales_document_id')
            ->join('customer_vehicles as v', 'v.id', '=', 'job_cards.vehicle_id')->leftJoin('customers as c', 'c.id', '=', 'v.customer_id')->groupBy('v.id', 'v.registration', 'c.id', 'c.name', 'v.next_service_date')
            ->selectRaw('v.id, v.registration, c.id as customer_id, c.name, v.next_service_date as next, COUNT(*) as n, MAX(job_cards.completed_at) as last, SUM(d.total_incl) as total')->orderByDesc('n')->limit(1000)->get();

        return $this->show($request, [$from, $to], [ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('customer', 'Owner', link: 'customer'), ListPage::col('visits', 'Visits', 'number'), ListPage::col('last', 'Last visit', 'date'), ListPage::col('total', 'Invoiced, with VAT', 'money'), ListPage::col('next', 'Next service', 'date')],
            $rows->map(fn ($r) => ['id' => $r->id, 'plate' => $r->registration, 'plate_id' => $r->id, 'customer' => $r->name, 'customer_id' => $r->customer_id, 'visits' => (int) $r->n, 'last' => substr((string) $r->last, 0, 10), 'total' => round((float) $r->total, 2), 'next' => $r->next ? substr((string) $r->next, 0, 10) : null]), ['note' => 'Click a car to see everything that was done to it.']);
    }

    public function comebacks(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $back = JobCard::seen()->whereNotNull('comeback_of_id')->fromDay('created_at', $from)->untilDay('created_at', $to)->with('vehicle:id,registration', 'customer:id,name', 'comebackOf.technician:id,name', 'labours', 'parts', 'timeLogs.technician:id,cost_rate')->latest('id')->limit(1000)->get();
        $claims = WarrantyClaim::seen()->fromDay('created_at', $from)->untilDay('created_at', $to)->with('jobCard.vehicle:id,registration', 'supplier:id,name')->latest('id')->limit(1000)->get();
        $done = JobCard::seen()->whereIn('status', self::DONE)->fromDay('completed_at', $from)->untilDay('completed_at', $to)->count();
        $rows = $back->map(fn (JobCard $j) => ['id' => "j{$j->id}", 'date' => $j->created_at->toDateString(), 'kind' => 'Came back', 'job_number' => $j->job_number, 'job_number_id' => $j->id, 'plate' => $j->vehicle?->registration, 'plate_id' => $j->vehicle_id, 'fault' => $j->reported_fault, 'who' => $j->comebackOf?->technician?->name, 'who_id' => $j->comebackOf?->technician_id, 'who_type' => 'technician', 'cost' => $j->totalCost(), 'returned' => null])
            ->concat($claims->map(fn (WarrantyClaim $c) => ['id' => "c{$c->id}", 'date' => $c->created_at->toDateString(), 'kind' => 'Claim on supplier', 'job_number' => $c->jobCard?->job_number, 'job_number_id' => $c->job_card_id, 'plate' => $c->jobCard?->vehicle?->registration, 'plate_id' => $c->jobCard?->vehicle_id, 'fault' => $c->fault, 'who' => $c->supplier?->name, 'who_id' => $c->supplier_id, 'who_type' => 'supplier', 'cost' => (float) $c->claim_amount, 'returned' => (float) $c->credit_amount]))->sortByDesc('date')->values();

        return $this->show($request, [$from, $to], [ListPage::col('date', 'Day', 'date'), ListPage::col('kind', 'What'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('plate', 'Car', link: 'vehicle'), ListPage::col('fault', 'What is wrong'), ListPage::col('who', 'First job by, or supplier', link: '*'), ListPage::col('cost', 'Cost', 'money'), ListPage::col('returned', 'Supplier gave back', 'money')], $rows,
            ['tiles' => [$this->tile('Cars that came back', $back->count()), $this->tile('Of the finished jobs', $done > 0 ? round($back->count() / $done * 100, 1) : 0, 'percent'), $this->tile('Claims on suppliers', $claims->count())]]);
    }

    // ── Money ────────────────────────────────────────────────────────────

    public function suppliers(Request $request, WeOweService $owe): Response|\Symfony\Component\HttpFoundation\Response
    {
        $rows = $owe->rows($this->branch());

        return ListPage::show($request, 'reports', [ListPage::col('name', 'Supplier', link: 'supplier'), ListPage::col('open', 'Bills', 'number'), ListPage::col('oldest_due', 'Oldest due', 'date'), ListPage::col('late', 'Late', 'money'), ListPage::col('soon', 'Due within a week', 'money'), ListPage::col('total', 'We owe', 'money')],
            $rows->map(fn ($r) => ['id' => $r['supplier_id'], 'name_id' => $r['supplier_id'], 'open' => count($r['items'])] + array_diff_key($r, ['items' => 1])), ['tiles' => [$this->tile('We owe', $rows->sum('total'), 'money'), $this->tile('Late', $rows->sum('late'), 'money')], 'empty' => 'We owe nobody anything.']);
    }

    public function receipts(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        [$from, $to] = ListPage::days($request);
        $base = CustomerReceipt::seen()->fromDay('receipt_date', $from)->untilDay('receipt_date', $to);
        $sum = (clone $base)->toBase()->selectRaw('COUNT(*) as n, SUM(amount) as v')->first();

        return $this->show($request, [$from, $to], [ListPage::col('date', 'Day', 'date', sort: 'receipt_date'), ListPage::col('receipt_number', 'Receipt', link: 'receipt'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('way', 'How'), ListPage::col('reference', 'Reference'), ListPage::col('amount', 'Amount', 'money', sort: 'amount')],
            $base->with('customer:id,name'), ['map' => fn (CustomerReceipt $r) => ['id' => $r->id, 'date' => $r->receipt_date->toDateString(), 'receipt_number' => $r->receipt_number, 'receipt_number_id' => $r->id, 'customer' => $r->customer?->name, 'customer_id' => $r->customer_id, 'way' => $r->paidIn()['name'] ?? Str::ucfirst($r->method), 'reference' => $r->reference, 'amount' => (float) $r->amount],
                'searchable' => ['receipt_number', 'reference', 'customer.name'], 'search' => 'Receipt or customer…', 'sort' => ['receipt_date' => 'desc', 'id' => 'desc'], 'tiles' => [$this->tile('Receipts', (int) $sum->n), $this->tile('Received', (float) $sum->v, 'money')], 'note' => 'Payments on accounts. Sales paid at the till are on End-of-Day Cash-Up.']);
    }

    public function outstanding(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $rows = OpenInvoices::query($this->branch())->leftJoin('customers as c', 'c.id', '=', 'd.customer_id')->selectRaw('d.id, d.document_number, d.document_date, d.total_incl, c.id as customer_id, c.name, c.payment_terms_days as terms, o.charge - o.paid as owing')->limit(2000)->get()
            ->map(function ($r) {
                $due = Carbon::parse($r->document_date)->addDays((int) $r->terms);

                return ['id' => $r->id, 'invoice_number' => $r->document_number, 'invoice_number_id' => $r->id, 'customer' => $r->name, 'customer_id' => $r->customer_id, 'date' => substr((string) $r->document_date, 0, 10), 'due' => $due->toDateString(), 'late' => $due->lt(today()) ? (int) $due->diffInDays(today()) : 0, 'total' => (float) $r->total_incl, 'owing' => round((float) $r->owing, 2)];
            });

        return ListPage::show($request, 'reports', [ListPage::col('invoice_number', 'Invoice', link: 'invoice'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('date', 'Day', 'date'), ListPage::col('due', 'Due', 'date'), ListPage::col('late', 'Days late', 'number'), ListPage::col('total', 'Total', 'money'), ListPage::col('owing', 'Still to pay', 'money')], $rows,
            ['tiles' => [$this->tile('Invoices', $rows->count()), $this->tile('Still to pay', $rows->sum('owing'), 'money'), $this->tile('Late', $rows->where('late', '>', 0)->sum('owing'), 'money')], 'empty' => 'Every invoice is paid.']);
    }

    // ── Small steps ──────────────────────────────────────────────────────

    private function show(Request $request, array $days, array $columns, mixed $rows, array $more = []): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'reports', $columns, $rows, $more + ['dates' => true, 'filters' => ['date_from' => $days[0], 'date_to' => $days[1]], 'empty' => 'Nothing in these days.']);
    }

    private function branch(): int|array|null
    {
        return app(BranchContext::class)->seen();
    }

    private function tile(string $label, float|int $value, string $type = 'number'): array
    {
        return ['label' => $label, 'value' => round($value, 2), 'type' => $type];
    }

    private function job(JobCard $j): array
    {
        return ['id' => $j->id, 'job_number' => $j->job_number, 'job_number_id' => $j->id, 'plate' => $j->vehicle?->registration, 'plate_id' => $j->vehicle_id, 'customer' => $j->customer?->name, 'customer_id' => $j->customer_id, 'technician' => $j->technician?->name, 'technician_id' => $j->technician_id];
    }
}
