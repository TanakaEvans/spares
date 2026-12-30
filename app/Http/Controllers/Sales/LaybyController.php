<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Concerns\SellsKits;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Layby;
use App\Models\LaybyPayment;
use App\Services\BranchContext;
use App\Services\LaybyService;
use App\Services\PayWayService;
use App\Services\PricingService;
use App\Services\SettingsService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class LaybyController extends Controller
{
    use ListQuery, SellsKits;

    public function __construct(private readonly LaybyService $laybys) {}

    private function laybysQuery(Request $request): Builder
    {
        return $this->listApply(
            Layby::seen()->with('customer:id,name')
                ->when($request->string('status')->toString(), fn ($q, $s) => $s === 'ready' ? $this->ready($q) : $q->where('status', $s)),
            $request,
            [
                'searchable' => ['layby_number', 'notes', 'customer.name'],
                'sortable' => [
                    'layby_number' => 'layby_number', 'created_at' => 'created_at',
                    'total' => 'total', 'deposit_paid' => 'deposit_paid', 'status' => 'status',
                ],
                'dateColumn' => 'created_at',
                'defaultSort' => ['id' => 'desc'],
            ]
        );
    }

    /** The filtered lay-by list as CSV or branded PDF (same filters as the grid). */
    public function export(Request $request): HttpResponse
    {
        $rows = new ListRows($this->laybysQuery($request), fn (Layby $l) => [
            $l->layby_number, $l->customer?->name, $l->created_at?->toDateString(),
            ucwords($l->status),
            number_format((float) $l->total, 2, '.', ''),
            number_format((float) $l->deposit_paid, 2, '.', ''),
            number_format($l->balance(), 2, '.', ''),
        ]);

        return ListExport::respond($request, 'laybys', 'Lay-bys',
            ['Lay-by No', 'Customer', 'Started', 'Status', 'Total', 'Paid', 'Balance'], $rows);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Sales/Laybys/Index', [
            'laybys' => $this->laybysQuery($request)->pages(20)
                ->withQueryString()
                ->through(fn (Layby $l) => [
                    'id' => $l->id, 'layby_number' => $l->layby_number,
                    'customer' => $l->customer?->name, 'customer_id' => $l->customer_id,
                    'total' => (float) $l->total, 'deposit_paid' => (float) $l->deposit_paid, 'balance' => $l->balance(), 'status' => $l->status, 'ready' => $l->isReady(),
                ]),
            'stats' => [
                'active' => (int) Layby::seen()->where('status', 'active')->count(),
                'ready' => (int) $this->ready(Layby::seen())->count(),
                'outstanding' => round((float) Layby::seen()->where('status', 'active')->selectRaw('COALESCE(SUM(total - deposit_paid), 0) outstanding')->value('outstanding'), 2),
            ],
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    /** `?for=`: a lay-by from before goods were kept on it gets its goods. */
    public function create(Request $request, SettingsService $settings): Response
    {
        $old = $request->integer('for') ? Layby::seen()->where('status', 'active')->whereNull('document_id')->with('customer')->findOrFail($request->integer('for')) : null;

        return Inertia::render('Sales/Laybys/Create', [
            'walkIn' => Customer::walkIn()->only(['id', 'name', 'customer_number']),
            'vatRate' => app(PricingService::class)->vatRate(),
            'leastPct' => (float) $settings->get('sales.layby_minimum_deposit_pct', app(BranchContext::class)->current()->id),
            'old' => $old ? ['id' => $old->id, 'number' => $old->layby_number, 'total' => (float) $old->total, 'customer' => $old->customer->forPicker()] : null,
        ]);
    }

    public function show(Layby $layby): Response
    {
        $layby->load('customer:id,name,customer_number', 'branch:id,name', 'payments.way', 'document.lines.part:id,part_number', 'invoice:id,document_number');

        return Inertia::render('Sales/Laybys/Show', [
            'layby' => [
                'id' => $layby->id,
                'layby_number' => $layby->layby_number,
                'status' => $layby->status,
                'ready' => $layby->isReady(),
                'customer' => $layby->customer?->only(['id', 'name', 'customer_number']),
                'branch' => $layby->branch?->only(['id', 'name']),
                'total' => (float) $layby->total,
                'deposit_paid' => (float) $layby->deposit_paid,
                'balance' => $layby->balance(),
                'kept' => (float) $layby->kept_amount,
                'notes' => $layby->notes,
                'created_at' => $layby->created_at?->toDateString(),
                'ended_on' => $layby->ended_on?->toDateString(),
                'invoice' => $layby->invoice?->only(['id', 'document_number']),
                'goods' => $layby->document?->lines->map(fn ($l) => ['id' => $l->id, 'part_id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->description,
                    'qty' => (float) $l->qty, 'total' => round((float) $l->line_total_incl + (float) $l->qty * (float) $l->deposit_unit, 2)]),
                'payments' => $layby->payments->sortByDesc('id')->values()->map(fn (LaybyPayment $p) => [
                    'id' => $p->id,
                    'amount' => (float) $p->amount,
                    'method' => $p->method,
                    'paid' => $p->paidIn(),
                    'reference' => $p->reference,
                    'paid_on' => $p->paid_on?->toDateString(),
                    'given_back' => (float) $p->given_back,
                ]),
            ],
        ]);
    }

    public function store(Request $request, BranchContext $branches): RedirectResponse
    {
        $data = $request->validate($this->goodsRules() + ['customer_id' => ['required', 'exists:customers,id'], 'notes' => ['nullable', 'string', 'max:500'], 'payments' => ['present', 'array'], ...PayWayService::rules()]);
        $branch = $branches->current()->id;
        $customer = Customer::findOrFail($data['customer_id']);

        return $this->try('payments', function () use ($data, $branch, $customer, $request) {
            $lines = $this->withDeposits([...($data['lines'] ?? []), ...$this->kitLines($data, $branch, $customer)]);
            $layby = $this->laybys->open($customer, $branch, $lines, $data['payments'], $data['notes'] ?? null, $request->user()->id);

            return redirect()->route('sales.laybys.show', $layby)->with('success', "Lay-by {$layby->layby_number} is made. Put the goods aside with this number on them.");
        });
    }

    public function goods(Request $request, Layby $layby): RedirectResponse
    {
        $data = $request->validate($this->goodsRules());

        return $this->try('goods', function () use ($data, $layby, $request) {
            $this->laybys->putGoods($layby, [...($data['lines'] ?? []), ...$this->kitLines($data, $layby->branch_id, $layby->customer)], $request->user()->id);

            return redirect()->route('sales.laybys.show', $layby)->with('success', 'The goods are kept aside for this lay-by.');
        });
    }

    public function addPayment(Request $request, Layby $layby): RedirectResponse
    {
        $data = $request->validate(['payments' => ['required', 'array', 'min:1'], ...PayWayService::rules()]);

        return $this->try('payments', function () use ($data, $layby, $request) {
            $layby = $this->laybys->pay($layby, $data['payments'], $request->user()->id);

            return back()->with('success', $layby->isReady() ? 'Paid up. Hand over the goods to finish it.' : 'Payment saved.');
        });
    }

    /** Paid up and collected: this makes the invoice. */
    public function handOver(Request $request, Layby $layby): RedirectResponse
    {
        return $this->try('layby', fn () => redirect()->route('sales.invoices.show', $this->laybys->handOver($layby, $request->user()->id))
            ->with('success', "Lay-by {$layby->layby_number} is finished. This is its invoice."));
    }

    public function cancel(Request $request, Layby $layby): RedirectResponse
    {
        $keep = (float) $request->validate(['keep' => ['required', 'numeric', 'min:0']])['keep'];

        return $this->try('keep', function () use ($layby, $keep, $request) {
            $this->laybys->cancel($layby, $keep, $request->user()->id);

            return back()->with('success', 'Lay-by cancelled. The goods can be sold again.');
        });
    }

    private function ready(Builder $query): Builder
    {
        return $query->where('status', 'active')->whereNotNull('document_id')->whereColumn('deposit_paid', '>=', 'total');
    }

    private function goodsRules(): array
    {
        return $this->kitRules() + [
            'lines' => ['nullable', 'required_without:kits', 'array'],
            'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    private function try(string $field, callable $work): RedirectResponse
    {
        try {
            return $work();
        } catch (DomainException $e) {
            return back()->withErrors([$field => $e->userMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors([$field => $e->getMessage()]);
        }
    }
}
