<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerNote;
use App\Models\CustomerReceipt;
use App\Models\CustomerVehicle;
use App\Models\DeliveryNote;
use App\Models\JobCard;
use App\Models\Layby;
use App\Models\PaymentPromise;
use App\Models\PriceList;
use App\Models\SalesDocument;
use App\Services\CountryService;
use App\Services\ForgetCustomer;
use App\Services\CreditLimits;
use App\Services\NumberSequenceService;
use App\Services\StatementService;
use App\Support\CsvExport;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CustomerController extends Controller
{
    use ListQuery;

    private function customersQuery(Request $request): Builder
    {
        return $this->listApply(
            Customer::query()
                ->with('group:id,name')
                ->when($request->string('type')->toString(), fn ($q, $t) => $q->where('type', $t))
                ->when($request->boolean('on_hold'), fn ($q) => $q->where('on_hold', true)),
            $request,
            [
                'searchable' => ['name', 'customer_number', 'phone', 'email', 'vat_number', 'tin'],
                'sortable' => [
                    'customer_number' => 'customer_number', 'name' => 'name',
                    'type' => 'type', 'credit_limit' => 'credit_limit',
                ],
                'defaultSort' => ['name' => 'asc'],
            ]
        );
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Customers/Index', [
            'customers' => $this->customersQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (Customer $c) => [
                    'id' => $c->id,
                    'customer_number' => $c->customer_number,
                    'name' => $c->name,
                    'type' => $c->type,
                    'group' => $c->group?->name,
                    'phone' => $c->phone,
                    'credit_limit' => (float) $c->credit_limit,
                    'on_hold' => $c->on_hold,
                    'is_walk_in' => $c->is_walk_in,
                ]),
            'filters' => $this->listFilters($request, ['type', 'on_hold']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Customers/Create', $this->formOptions());
    }

    private const WAITS = ' The higher credit limit waits for approval.';

    public function store(Request $request, NumberSequenceService $sequences, CreditLimits $limits): RedirectResponse|JsonResponse
    {
        $data = $this->validateCustomer($request);
        $data['customer_number'] = $sequences->next('customer');
        $wanted = (float) $data['credit_limit'];
        $waits = $limits->waits($wanted, 0, $request->user());

        $customer = Customer::create(['credit_limit' => $limits->now($wanted, 0, $request->user())] + $data);
        if ($waits) {
            $limits->ask($customer, $wanted, $request->user());
        }

        // Added from inside another screen (till, job card): stay there.
        if ($request->wantsJson()) {
            return response()->json(['customer' => $customer->fresh()->forPicker()], 201);
        }

        return redirect()->route('customers.show', $customer)
            ->with($waits ? 'warning' : 'success', "Customer {$customer->customer_number} {$customer->name} saved.".($waits ? self::WAITS : ''));
    }

    public function show(Customer $customer): Response
    {
        $customer->load('group:id,name,price_list_id', 'priceList:id,name');

        $documents = SalesDocument::seen()->where('customer_id', $customer->id)
            ->whereIn('document_type', ['invoice', 'credit_note'])
            ->where('status', 'posted')
            ->latest('document_date')->latest('id')
            ->limit(50)
            ->get(['id', 'document_number', 'document_type', 'document_date', 'total_incl', 'credit_mode']);

        return Inertia::render('Customers/Show', [
            'customer' => [
                'id' => $customer->id,
                'customer_number' => $customer->customer_number,
                'name' => $customer->name,
                'trading_name' => $customer->trading_name,
                'type' => $customer->type,
                'vat_number' => $customer->vat_number,
                'tin' => $customer->tin,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'city' => $customer->city,
                'group' => $customer->group?->name,
                'group_id' => $customer->customer_group_id,
                'price_list' => $customer->priceList?->name,
                'price_list_id' => $customer->price_list_id,
                'effective_price_list' => $customer->effectivePriceList()?->name,
                'effective_price_list_id' => $customer->effectivePriceList()?->id,
                'payment_terms_days' => $customer->payment_terms_days,
                'credit_limit' => (float) $customer->credit_limit,
                'limit_asked' => ($asked = ApprovalRequest::whereMorphedTo('subject', $customer)->where('rule', 'credit_limit')->where('status', 'waiting')->value('amount')) === null ? null : (float) $asked,
                'on_hold' => $customer->on_hold,
                'hold_reason' => $customer->hold_reason,
                'is_walk_in' => $customer->is_walk_in,
                'is_active' => $customer->is_active,
                'notes' => $customer->notes,
                'ar_balance' => $customer->arBalance(),
                'available_credit' => round((float) $customer->credit_limit - $customer->arBalance(), 2),
            ],
            'documents' => $documents->map(fn (SalesDocument $d) => [
                'id' => $d->id,
                'document_number' => $d->document_number,
                'document_type' => $d->document_type,
                'document_date' => $d->document_date->toDateString(),
                'total_incl' => (float) $d->total_incl,
                'credit_mode' => $d->credit_mode,
            ]),
            'promise' => PaymentPromise::where('customer_id', $customer->id)->where('status', 'open')->oldest('promised_for')->first()?->only(['amount', 'promised_for']),
            'related' => $this->related($customer),
        ]);
    }

    /**
     * Everything else this customer touches (UI-13 "Connected to" card):
     * vehicles, workshop jobs, receipts, lay-bys, delivery notes and the
     * comms log — the ten most recent of each, with ids so they link.
     *
     * @return array<string,mixed>
     */
    private function related(Customer $customer): array
    {
        $recent = fn ($query) => $query->where('customer_id', $customer->id)->latest('id')->limit(10)->get();

        return [
            'vehicles' => $recent(CustomerVehicle::query()->with('make:id,name', 'model:id,name'))
                ->map(fn (CustomerVehicle $v) => ['id' => $v->id, 'label' => $v->label()])->values(),
            'jobs' => $recent(JobCard::seen())
                ->map(fn (JobCard $j) => ['id' => $j->id, 'label' => $j->job_number, 'status' => $j->status])->values(),
            'receipts' => $recent(CustomerReceipt::seen())
                ->map(fn (CustomerReceipt $r) => ['id' => $r->id, 'label' => $r->receipt_number, 'amount' => (float) $r->amount])->values(),
            'laybys' => $recent(Layby::seen())
                ->map(fn (Layby $l) => ['id' => $l->id, 'label' => $l->layby_number, 'status' => $l->status])->values(),
            'delivery_notes' => $recent(DeliveryNote::seen())
                ->map(fn (DeliveryNote $d) => ['id' => $d->id, 'label' => $d->delivery_number, 'status' => $d->status])->values(),
            'comms_count' => CustomerNote::query()->where('customer_id', $customer->id)->count(),
        ];
    }

    /** A person asked us to remove their details (POPIA). */
    public function forget(Request $request, Customer $customer, ForgetCustomer $service): RedirectResponse
    {
        $kept = $service->keepsName($customer);
        $service->forget($customer, $request->user()->id);

        return redirect()->route('customers.show', $customer)->with('success', $kept
            ? 'Contact details, address and notes were removed. The name stays because the tax law wants invoices kept with the buyer\'s name.'
            : 'All details of this person were removed.');
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('Customers/Edit', array_merge($this->formOptions(), [
            'customer' => $customer->only([
                'id', 'customer_number', 'type', 'name', 'trading_name', 'vat_number', 'tin',
                'email', 'phone', 'address', 'city', 'customer_group_id', 'price_list_id',
                'payment_terms_days', 'credit_limit', 'is_active', 'notes', 'no_follow_ups', 'needs_order_number',
            ]),
        ]));
    }

    public function update(Request $request, Customer $customer, CreditLimits $limits): RedirectResponse
    {
        $data = $this->validateCustomer($request);
        [$wanted, $old] = [(float) $data['credit_limit'], (float) $customer->credit_limit];
        $waits = $limits->waits($wanted, $old, $request->user());
        $customer->update(['credit_limit' => $limits->now($wanted, $old, $request->user())] + $data);
        if ($waits) {
            $limits->ask($customer, $wanted, $request->user());
        }

        return redirect()->route('customers.show', $customer)
            ->with($waits ? 'warning' : 'success', "Customer {$customer->name} updated.".($waits ? self::WAITS : ''));
    }

    /** Place on / release from credit hold (audited state change). */
    public function toggleHold(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'on_hold' => ['required', 'boolean'],
            'hold_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($customer->is_walk_in) {
            return back()->withErrors(['on_hold' => 'The walk-in Cash Customer cannot be held.']);
        }

        $customer->update([
            'on_hold' => $data['on_hold'],
            'hold_reason' => $data['on_hold'] ? ($data['hold_reason'] ?? 'Manual hold') : null,
        ]);

        return back()->with('success', $data['on_hold']
            ? "{$customer->name} placed on credit hold."
            : "{$customer->name} released from hold.");
    }

    /** Account statement PDF (Module 5.5): on-account activity + running balance + ageing. */
    public function statement(Customer $customer, StatementService $statements): HttpResponse
    {
        return $statements->pdf($customer)->stream("statement-{$customer->customer_number}.pdf");
    }

    /** Same account statement as a CSV (Module 5.5 export). */
    public function statementCsv(Customer $customer, StatementService $statements): HttpResponse
    {
        $rows = $statements->rows($customer)->map(fn ($r) => [
            $r['date'], $r['ref'], $r['detail'],
            number_format($r['debit'], 2, '.', ''),
            number_format($r['credit'], 2, '.', ''),
            number_format($r['balance'], 2, '.', ''),
        ]);

        return CsvExport::download(
            "statement-{$customer->customer_number}",
            ['Date', 'Reference', 'Detail', 'Debit', 'Credit', 'Balance'],
            $rows,
        );
    }

    /** The customer directory as a CSV or PDF export (honours the same filters). */
    public function export(Request $request): HttpResponse
    {
        $balances = Customer::balances();
        $rows = new ListRows($this->customersQuery($request), fn (Customer $c) => [
                $c->customer_number, $c->name, $c->type, $c->group?->name, $c->phone, $c->email, $c->city,
                number_format((float) $c->credit_limit, 2, '.', ''),
                number_format($balances[$c->id] ?? 0, 2, '.', ''),
                $c->on_hold ? 'yes' : 'no',
            ]);

        return ListExport::respond($request, 'customers', 'Customer Directory', [
            'Customer #', 'Name', 'Type', 'Group', 'Phone', 'Email', 'City', 'Credit limit', 'Account balance', 'On hold',
        ], $rows);
    }

    private function formOptions(): array
    {
        return [
            'groups' => CustomerGroup::orderBy('name')->get(['id', 'name']),
            'priceLists' => PriceList::where('is_active', true)->orderBy('name')->get(['id', 'name', 'is_default']),
            'types' => ['individual', 'business', 'fleet', 'dealer'],
            'tinLabel' => app(CountryService::class)->fact('fiscal') ? app(CountryService::class)->fact('tax_number_label') : null,
        ];
    }

    private function validateCustomer(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'in:individual,business,fleet,dealer'],
            'name' => ['required', 'string', 'max:255'],
            'trading_name' => ['nullable', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:30'],
            'tin' => app(CountryService::class)->fact('fiscal') ? ['nullable', 'digits:10'] : ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'customer_group_id' => ['nullable', 'exists:customer_groups,id'],
            'price_list_id' => ['nullable', 'exists:price_lists,id'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'no_follow_ups' => ['boolean'], 'needs_order_number' => ['boolean'],
        ]);
    }
}
