<?php

namespace App\Http\Controllers;

use App\Exceptions\PortalException;
use App\Models\PartFitment;
use App\Models\PortalUser;
use App\Models\SalesDocument;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\ArReceiptService;
use App\Services\DocumentIdentityService;
use App\Services\DocumentPaper;
use App\Services\PasswordPolicy;
use App\Services\Portal\PortalAccounts;
use App\Services\Portal\PortalOrders;
use App\Services\Portal\PortalShop;
use App\Services\StatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** The trade portal (docs/modules/02-sales-pos/2.15). Everything is asked for with the id of the customer who is logged in. */
class PortalController extends Controller
{
    private const PAPERS = ['invoice' => ['invoice', ['posted']], 'credit' => ['credit_note', ['posted']], 'quote' => ['quotation', ['open', 'converted']]];

    public function __construct(private readonly PortalAccounts $accounts, private readonly PortalShop $shop, private readonly PortalOrders $orders) {}

    public function login(): Response|RedirectResponse
    {
        return Auth::guard('portal')->check() ? redirect()->route('portal.parts') : Inertia::render('Login');
    }

    public function enter(Request $request): RedirectResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:150'], 'password' => ['required', 'string', 'max:200']]);
        try {
            return $this->in($request, $this->accounts->check($data['login'], $data['password']));
        } catch (PortalException $e) {
            return back()->withErrors(['login' => $e->userMessage()]);
        }
    }

    public function welcome(string $token): Response
    {
        $person = $this->accounts->byLink($token);

        return $person ? Inertia::render('Welcome', ['token' => $token, 'name' => $person->name, 'login' => $person->login, 'customer' => $person->customer->name])
            : Inertia::render('Closed', ['message' => 'This link was used already or is too old. Ask us for a new one.', 'login' => true]);
    }

    public function choose(Request $request, string $token, PasswordPolicy $policy): RedirectResponse
    {
        $person = $this->accounts->byLink($token);
        if (! $person) {
            return redirect()->route('portal.welcome', $token);
        }
        $data = $request->validate(['password' => ['required', 'confirmed', 'max:200', $policy->rule()]]);
        $this->accounts->choosePassword($person, $data['password']);

        return $this->in($request, $person);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('portal')->logout();
        $request->session()->forget('portal.since');
        $request->session()->regenerate();

        return redirect()->route('portal.login');
    }

    public function parts(): Response
    {
        return Inertia::render('Parts', ['makes' => VehicleMake::active()->whereIn('id', PartFitment::select('make_id'))->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])]);
    }

    public function models(VehicleMake $make): JsonResponse
    {
        return response()->json(VehicleModel::where('make_id', $make->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'year_from', 'year_to']));
    }

    public function find(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'make' => ['nullable', 'integer'], 'model' => ['nullable', 'integer'], 'year' => ['nullable', 'integer', 'min:1950', 'max:2100']]);
        $words = trim($data['q'] ?? '');
        if (mb_strlen($words) < 2 && empty($data['make'])) {
            return response()->json(['parts' => [], 'more' => 0]);
        }

        return response()->json($this->shop->search($this->me(), $words, $data['make'] ?? null, $data['model'] ?? null, $data['year'] ?? null));
    }

    public function basket(): Response
    {
        return Inertia::render('Basket', ['needsNumber' => (bool) $this->me()->customer->needs_order_number, 'onHold' => (bool) $this->me()->customer->on_hold]);
    }

    /** Today's prices of what is in the basket. */
    public function prices(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:200'], 'ids.*' => ['integer']]);

        return response()->json(['parts' => $this->shop->byId($this->me(), $data['ids'])]);
    }

    public function total(Request $request): JsonResponse
    {
        $data = $request->validate(['lines' => ['required', 'array', 'max:200'], 'lines.*.part_id' => ['required', 'integer'], 'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:99999']]);

        return response()->json($this->shop->total($this->me(), $data['lines']));
    }

    public function order(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*.part_id' => ['required', 'integer'], 'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'total' => ['required', 'numeric'], 'key' => ['required', 'string', 'size:32'], 'order_number' => ['nullable', 'string', 'max:50'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $order = $this->orders->place($this->me(), $data['lines'], (float) $data['total'], "web-{$data['key']}", $data['order_number'] ?? null, $data['note'] ?? null);
        } catch (PortalException $e) {
            return back()->withErrors(['order' => $e->userMessage()]);
        }

        return redirect()->route('portal.orders.show', $order->id)->with('success', "Thank you. Order {$order->document_number} is with us. We will confirm it.");
    }

    public function orders(): Response
    {
        return Inertia::render('Orders', ['orders' => $this->mine()->where('document_type', 'order')->with('lines:id,document_id,qty_waiting')->latest('id')->pages(20)->through(fn (SalesDocument $o) => $this->row($o))]);
    }

    public function showOrder(int $order): Response
    {
        $o = $this->mine()->where('document_type', 'order')->with('lines.part:id,part_number', 'branch:id,name', 'children')->findOrFail($order);

        return Inertia::render('Order', ['order' => $this->row($o) + [
            'note' => $o->from_portal ? $o->notes : null, 'reason' => $o->status === 'cancelled' ? $o->reason : null, 'branch' => $o->branch?->name, 'subtotal' => (float) $o->subtotal_excl, 'vat' => (float) $o->vat_amount, 'deposits' => (float) $o->deposits_total,
            'invoice' => $o->children->where('document_type', 'invoice')->where('customer_id', $o->customer_id)->first()?->only('id', 'document_number'),
            'lines' => $o->lines->map(fn ($l) => ['id' => $l->id, 'part_number' => $l->part?->part_number, 'description' => $l->description, 'qty' => (float) $l->qty, 'price' => (float) $l->unit_price, 'total' => (float) $l->line_total_incl, 'coming' => (float) $l->qty_waiting]),
        ]]);
    }

    public function takeBack(int $order): RedirectResponse
    {
        try {
            $this->orders->decline($this->mine()->where('document_type', 'order')->findOrFail($order), 'Taken back by the customer', null);
        } catch (PortalException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', 'The order is taken back.');
    }

    public function account(Request $request, ArReceiptService $receipts, StatementService $statements, DocumentIdentityService $identity): Response
    {
        $customer = $this->me()->customer;
        $open = collect($receipts->openInvoices($customer))->map(fn ($r) => $r + ['late' => $r['due_date'] < today()->toDateString()]);
        $kind = array_key_exists((string) $request->query('show'), self::PAPERS) ? (string) $request->query('show') : 'invoice';

        return Inertia::render('Account', [
            'owes' => $customer->arBalance(), 'late' => round((float) $open->where('late', true)->sum('outstanding'), 2), 'limit' => (float) $customer->credit_limit, 'open' => $open->values(),
            'bank' => collect($identity->for($this->me()->branch_id))->only('bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch_code')->filter(), 'reference' => $customer->customer_number,
            'statement' => $statements->rows($customer)->reverse()->take(15)->values(), 'show' => $kind,
            'papers' => $this->papers($kind)->latest('document_date')->latest('id')->pages(20)->withQueryString()->through(fn (SalesDocument $d) => ['id' => $d->id, 'number' => $d->document_number, 'date' => $d->document_date->toDateString(), 'total' => (float) $d->total_incl, 'order_number' => $d->order_number]),
        ]);
    }

    public function paper(DocumentPaper $paper, string $kind, int $id): Plain
    {
        abort_unless($kind === 'statement' || isset(self::PAPERS[$kind]), 404);
        $of = $kind === 'statement' ? $this->me()->customer : $this->papers($kind)->findOrFail($id);

        return $paper->pdf($kind, $of)->stream($paper->number($kind, $of).'.pdf')->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    private function me(): PortalUser
    {
        return Auth::guard('portal')->user();
    }

    /** The one door to documents: only of this customer. */
    private function mine()
    {
        return SalesDocument::where('customer_id', $this->me()->customer_id);
    }

    private function papers(string $kind)
    {
        return $this->mine()->where('document_type', self::PAPERS[$kind][0])->whereIn('status', self::PAPERS[$kind][1]);
    }

    private function row(SalesDocument $o): array
    {
        return ['id' => $o->id, 'number' => $o->document_number, 'date' => $o->document_date->toDateString(), 'total' => (float) $o->total_incl, 'order_number' => $o->order_number, 'status' => $o->status === 'confirmed' && $o->lines->contains(fn ($l) => (float) $l->qty_waiting > 0) ? 'coming' : $o->status];
    }

    private function in(Request $request, PortalUser $person): RedirectResponse
    {
        Auth::guard('portal')->login($person);
        $request->session()->regenerate();
        $request->session()->put('portal.since', now()->getTimestamp());

        return redirect()->route('portal.parts');
    }
}
