<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\PortalException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PortalUser;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Services\BranchContext;
use App\Services\Portal\PortalAccounts;
use App\Services\Portal\PortalOrders;
use App\Services\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sell › Online orders: what customers ordered on the portal, and who may do so. */
class OnlineOrderController extends Controller
{
    public function __construct(private readonly PortalOrders $orders, private readonly PortalAccounts $accounts, private readonly BranchContext $branches) {}

    public function index(Request $request): Response
    {
        $waiting = SalesDocument::seen()->where('from_portal', true)->where('status', PortalOrders::WAITING)->with('customer', 'lines.part:id,part_number', 'branch:id,name')->oldest('id')->limit(50)->get();
        $free = StockLevel::whereIn('part_id', $waiting->flatMap->lines->pluck('part_id')->unique())->whereIn('branch_id', $waiting->pluck('branch_id')->unique())->get()->keyBy(fn ($l) => "{$l->branch_id}-{$l->part_id}");
        $people = PortalUser::whereIn('id', $waiting->pluck('portal_user_id'))->pluck('name', 'id');

        return Inertia::render('Sales/OnlineOrders/Index', [
            'waiting' => $waiting->map(fn (SalesDocument $o) => [
                'id' => $o->id, 'number' => $o->document_number, 'at' => $o->created_at->toIso8601String(), 'by' => $people[$o->portal_user_id] ?? null, 'branch' => $o->branch?->name, 'order_number' => $o->order_number, 'note' => $o->notes, 'total' => (float) $o->total_incl,
                'customer' => ['id' => $o->customer_id, 'name' => $o->customer->name, 'phone' => $o->customer->phone, 'owes' => $o->customer->arBalance(), 'limit' => (float) $o->customer->credit_limit, 'on_hold' => (bool) $o->customer->on_hold],
                'lines' => $o->lines->map(fn ($l) => ['id' => $l->id, 'part_id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->description, 'qty' => (float) $l->qty, 'free' => max(0, (float) ($free->get("{$o->branch_id}-{$l->part_id}")?->qty_available ?? 0))]),
            ]),
            'answered' => SalesDocument::seen()->where('from_portal', true)->where('status', '!=', PortalOrders::WAITING)->with('customer:id,name')->latest('updated_at')->limit(15)->get()
                ->map(fn (SalesDocument $o) => ['id' => $o->id, 'number' => $o->document_number, 'date' => $o->document_date->toDateString(), 'customer' => $o->customer?->name, 'customer_id' => $o->customer_id, 'total' => (float) $o->total_incl, 'status' => $o->status, 'reason' => $o->reason]),
            'people' => $request->user()->mayUse('sales.online-orders.people.store') ? PortalUser::reachable()->with('customer:id,name', 'branch:id,name')->orderBy('name')->limit(500)->get()
                ->map(fn (PortalUser $p) => $p->only('id', 'name', 'login', 'is_active', 'customer_id') + ['customer' => $p->customer?->name, 'branch' => $p->branch?->name, 'state' => ! $p->is_active ? 'off' : ($p->password ? 'in' : ($p->link_until?->isFuture() ? 'invited' : 'late')), 'seen' => $p->last_seen_at?->toDateString()]) : null,
            'give' => $request->integer('give') && $request->user()->mayUse('sales.online-orders.people.store') ? Customer::where('is_walk_in', false)->find($request->integer('give'), ['id', 'name', 'customer_number', 'email', 'phone']) : null,
            'address' => route('portal.login'),
            'branches' => $this->branches->choices(),
        ]);
    }

    public function accept(Request $request, SalesDocument $order): RedirectResponse
    {
        try {
            $short = $this->orders->accept($order, $request->user());
        } catch (PortalException $e) {
            return back()->with('error', $e->userMessage());
        }
        $to = redirect()->route('sales.orders.show', $order);

        return $short ? $to->with('warning', 'Accepted. There is not enough on the shelf of: '.implode(', ', $short).'.') : $to->with('success', "Order {$order->document_number} is accepted and the parts are kept aside.");
    }

    public function decline(Request $request, SalesDocument $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Say why, the customer sees it.']);
        try {
            $this->orders->decline($order, $data['reason'], $request->user());
        } catch (PortalException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', 'The customer sees your answer.');
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'exists:customers,id'], 'name' => ['required', 'string', 'max:120'], 'login' => ['required', 'string', 'max:150'], 'branch_id' => ['nullable', 'exists:branches,id']]);
        try {
            [$person, $link] = $this->accounts->invite(Customer::findOrFail($data['customer_id']), $data['name'], $data['login'], (int) ($data['branch_id'] ?? $this->branches->current()->id), $request->user());
        } catch (PortalException $e) {
            return response()->json(['message' => $e->userMessage()], 422);
        }

        return $this->give($person, $link);
    }

    public function link(PortalUser $person): JsonResponse
    {
        return $this->give($person, $this->accounts->link($person));
    }

    public function off(Request $request, PortalUser $person): RedirectResponse
    {
        $this->accounts->switchOff($person, $request->user());

        return back()->with('success', "{$person->name} cannot log in any more.");
    }

    private function give(PortalUser $person, string $link): JsonResponse
    {
        $phone = str_contains($person->login, '@') ? $person->customer->phone : $person->login;

        return response()->json(['link' => $link, 'name' => $person->name, 'whatsapp' => app(ReminderService::class)->whatsapp($phone, "Good day {$person->name}, with this link you choose your password and can order parts from us online:\n{$link}")]);
    }
}
