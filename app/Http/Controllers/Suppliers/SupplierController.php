<?php

namespace App\Http\Controllers\Suppliers;

use App\Models\DocumentSend;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Supplier;
use App\Services\NumberSequenceService;
use App\Support\ListExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SupplierController extends Controller
{
    /** Supplier directory as a CSV or PDF export (honours the search filter). */
    public function export(Request $request): HttpResponse
    {
        $balances = Supplier::balances();
        $rows = Supplier::when($request->string('search')->toString(), fn ($q, $s) => $q->where(
            fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhere('supplier_number', 'like', "%{$s}%")
        ))
            ->orderBy('name')->get()
            ->map(fn (Supplier $s) => [
                $s->supplier_number, $s->name, $s->type, $s->phone, $s->email, $s->city,
                $s->lead_time_days, $s->payment_terms_days,
                number_format($balances[$s->id] ?? 0, 2, '.', ''),
                $s->is_active ? 'active' : 'inactive',
            ]);

        return ListExport::respond($request, 'suppliers', 'Supplier Directory', [
            'Supplier #', 'Name', 'Type', 'Phone', 'Email', 'City', 'Days to deliver', 'Terms (days)', 'Account balance', 'Status',
        ], $rows);
    }

    use ListQuery;

    private function suppliersQuery(Request $request): Builder
    {
        return $this->listApply(
            Supplier::withCount(['purchaseOrders' => fn ($q) => $q->seen()]),
            $request,
            [
                'searchable' => ['name', 'supplier_number', 'phone', 'email'],
                'sortable' => [
                    'supplier_number' => 'supplier_number', 'name' => 'name',
                    'type' => 'type', 'lead_time_days' => 'lead_time_days',
                ],
                'defaultSort' => ['name' => 'asc'],
            ]
        );
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Suppliers/Index', [
            'suppliers' => $this->suppliersQuery($request)
                ->pages(25)
                ->withQueryString()
                ->through(fn (Supplier $s) => [
                    'id' => $s->id,
                    'supplier_number' => $s->supplier_number,
                    'name' => $s->name,
                    'type' => $s->type,
                    'phone' => $s->phone,
                    'lead_time_days' => $s->lead_time_days,
                    'is_active' => $s->is_active,
                    'purchase_orders_count' => $s->purchase_orders_count,
                    'ap_balance' => $s->apBalance(),
                ]),
            'filters' => $this->listFilters($request),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Suppliers/Create', [
            'currencies' => Currency::active()->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request, NumberSequenceService $sequences): RedirectResponse
    {
        $data = $this->validated($request);
        $data['supplier_number'] = $sequences->next('supplier');

        $supplier = Supplier::create($data);

        return redirect()->route('suppliers.show', $supplier)
            ->with('success', "Supplier {$supplier->name} created ({$supplier->supplier_number}).");
    }

    public function show(Supplier $supplier): Response
    {
        $supplier->load(['contacts', 'currency:id,code',
            'priceLists' => fn ($q) => $q->latest()->withCount('items'),
            'invoices' => fn ($q) => $q->seen()->latest()->limit(15)->with('grn:id,grn_number'),
            'purchaseOrders' => fn ($q) => $q->seen()->latest()->limit(15),
            'grns' => fn ($q) => $q->seen()->latest('received_date')->latest('id')->limit(15)->with('purchaseOrder:id,po_number'),
            'returns' => fn ($q) => $q->seen()->latest('id')->limit(15),
            'payments' => fn ($q) => $q->seen()->latest('payment_date')->latest('id')->limit(15),
            'approvedParts' => fn ($q) => $q->orderByDesc('is_preferred')->with('part:id,part_number')->limit(50),
        ]);
        $activePriceList = $supplier->priceLists->firstWhere('status', 'active');

        return Inertia::render('Suppliers/Show', [
            'sends' => DocumentSend::where('supplier_id', $supplier->id)->with('user:id,name')->latest('id')->limit(50)->get()->map->row(),
            'supplier' => [
                'id' => $supplier->id,
                'supplier_number' => $supplier->supplier_number,
                'name' => $supplier->name,
                'trading_name' => $supplier->trading_name,
                'type' => $supplier->type,
                'vat_number' => $supplier->vat_number,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'city' => $supplier->city,
                'country' => $supplier->country,
                'currency' => $supplier->currency?->code,
                'payment_terms_days' => $supplier->payment_terms_days,
                'lead_time_days' => $supplier->lead_time_days,
                'is_active' => $supplier->is_active,
                'notes' => $supplier->notes,
                'ap_balance' => $supplier->apBalance(),
                'contacts' => $supplier->contacts,
                'price_lists' => $supplier->priceLists->map(fn ($pl) => [
                    'id' => $pl->id, 'name' => $pl->name, 'status' => $pl->status,
                    'items_count' => $pl->items_count, 'matched_count' => $pl->matched_count,
                    'unmatched_count' => $pl->unmatched_count,
                    'effective_date' => $pl->effective_date?->toDateString(),
                ]),
                'purchase_orders' => $supplier->purchaseOrders->map(fn ($po) => [
                    'id' => $po->id, 'po_number' => $po->po_number, 'status' => $po->status,
                    'order_date' => $po->order_date->toDateString(), 'total' => (float) $po->total,
                ]),
                'invoices' => $supplier->invoices->map(fn ($inv) => [
                    'id' => $inv->id, 'supplier_ref' => $inv->supplier_ref, 'status' => $inv->status,
                    'invoice_date' => $inv->invoice_date->toDateString(),
                    'due_date' => $inv->due_date?->toDateString(), 'total' => (float) $inv->total,
                    'grn_id' => $inv->grn_id, 'grn_number' => $inv->grn?->grn_number,
                ]),
                'grns' => $supplier->grns->map(fn ($g) => [
                    'id' => $g->id, 'grn_number' => $g->grn_number, 'status' => $g->status,
                    'received_date' => $g->received_date->toDateString(),
                    'po_id' => $g->po_id, 'po_number' => $g->purchaseOrder?->po_number,
                ]),
                'returns' => $supplier->returns->map(fn ($r) => [
                    'id' => $r->id, 'return_number' => $r->return_number, 'status' => $r->status,
                    'credit_total' => $r->credit_total !== null ? (float) $r->credit_total : null,
                ]),
                'payments' => $supplier->payments->map(fn ($p) => [
                    'id' => $p->id, 'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date->toDateString(), 'amount' => (float) $p->amount,
                ]),
                'active_price_list' => $activePriceList ? [
                    'id' => $activePriceList->id, 'name' => $activePriceList->name,
                ] : null,
                'approved_parts' => $supplier->approvedParts->map(fn ($a) => [
                    'id' => $a->id, 'part_id' => $a->part_id, 'part_number' => $a->part?->part_number,
                    'is_preferred' => $a->is_preferred,
                ]),
            ],
        ]);
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('Suppliers/Edit', [
            'supplier' => $supplier->only([
                'id', 'supplier_number', 'name', 'trading_name', 'type', 'tax_number',
                'vat_number', 'currency_id', 'payment_terms_days', 'credit_limit',
                'lead_time_days', 'minimum_order_value', 'email', 'phone', 'address',
                'city', 'country', 'bank_name', 'bank_branch_code', 'bank_account_name',
                'bank_account_number', 'is_active', 'notes',
            ]),
            'currencies' => Currency::active()->get(['id', 'code', 'name']),
        ]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return redirect()->route('suppliers.show', $supplier)
            ->with('success', "Supplier {$supplier->name} updated.");
    }

    public function storeContact(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        if ($data['is_primary'] ?? false) {
            $supplier->contacts()->update(['is_primary' => false]);
        }

        $supplier->contacts()->create($data);

        return back()->with('success', "Contact {$data['name']} added.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'trading_name' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'in:local,import,manufacturer,distributor,wholesaler'],
            'tax_number' => ['nullable', 'string', 'max:30'],
            'vat_number' => ['nullable', 'string', 'max:30'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:365'],
            'minimum_order_value' => ['nullable', 'numeric', 'min:0'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_branch_code' => ['nullable', 'string', 'max:20'],
            'bank_account_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        // NOT NULL columns with defaults: empty form values must not insert NULL.
        $data['credit_limit'] = $data['credit_limit'] ?? 0;
        $data['minimum_order_value'] = $data['minimum_order_value'] ?? 0;

        return $data;
    }
}
