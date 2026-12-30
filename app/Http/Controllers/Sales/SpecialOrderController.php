<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\SellsKits;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\SpecialOrder;
use App\Services\BranchContext;
use App\Services\CurrencyService;
use App\Services\ReminderService;
use App\Services\SpecialOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SpecialOrderController extends Controller
{
    use SellsKits;

    public function __construct(private readonly SpecialOrderService $specials) {}

    public function index(ReminderService $messages, CurrencyService $money): Response
    {
        return Inertia::render('Sales/SpecialOrders', [
            'orders' => SpecialOrder::seen()->whereIn('status', ['waiting', 'here'])->with('order.customer', 'order.lines.part:id,part_number', 'branch')->oldest('id')->limit(300)->get()
                ->map(function (SpecialOrder $s) use ($messages, $money) {
                    $order = $s->order;
                    $left = round((float) $order->total_incl - ($s->deposit_state === 'held' ? (float) $s->deposit : 0), 2);
                    $shop = $s->branch?->name;

                    return [
                        'id' => $s->id, 'order_id' => $s->order_id, 'order_number' => $order->document_number, 'date' => $s->created_at->toDateString(), 'status' => $s->status,
                        'customer_id' => $order->customer_id, 'customer' => $order->customer?->name, 'phone' => $order->customer?->phone, 'total' => (float) $order->total_incl, 'deposit' => (float) $s->deposit, 'deposit_state' => $s->deposit_state, 'left' => $left,
                        'parts' => $order->lines->map(fn ($l) => ['id' => $l->part_id, 'number' => $l->part?->part_number, 'qty' => (float) $l->qty, 'waiting' => (float) $l->qty_waiting]),
                        'here_on' => $s->here_on?->toDateString(), 'told_on' => $s->told_on?->toDateString(), 'not_collected' => $this->specials->notCollected($s),
                        'whatsapp' => $s->status === 'here' ? $messages->whatsapp($order->customer?->phone, "Good day {$order->customer?->name}. The part you ordered is here: ".$order->lines->pluck('description')->take(3)->join(', ').". Order {$order->document_number}. ".($left > 0 ? 'To pay when you collect: '.$money->say($left).'. ' : '')."{$shop}") : null,
                    ];
                }),
        ]);
    }

    public function store(Request $request, BranchContext $branches): RedirectResponse
    {
        $data = $request->validate($this->kitRules() + [
            'customer_id' => ['required', 'exists:customers,id'], 'lines' => ['nullable', 'required_without:kits', 'array'], 'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'], 'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'], 'lines.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit' => ['nullable', 'numeric', 'min:0'], 'deposit_method' => ['nullable', 'in:cash,card,eft'],
        ]);
        $branch = $branches->current()->id;
        $customer = Customer::findOrFail($data['customer_id']);
        try {
            $lines = $this->withDeposits([...($data['lines'] ?? []), ...$this->kitLines($data, $branch, $customer)]);
            $special = $this->specials->open($customer, $branch, $lines, (float) ($data['deposit'] ?? 0), $data['deposit_method'] ?? null, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['special' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['special' => $e->getMessage()]);
        }

        return redirect()->route('sales.orders.show', $special->order_id)->with('success', 'Saved. The part is now on What to order.');
    }

    public function told(SpecialOrder $special): RedirectResponse
    {
        $special->update(['told_on' => now()->toDateString()]);

        return back()->with('success', 'Marked as told.');
    }

    public function cancel(Request $request, SpecialOrder $special): RedirectResponse
    {
        $back = $request->validate(['give_back' => ['required', 'boolean']])['give_back'];
        try {
            $this->specials->cancel($special, (bool) $back, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['special' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['special' => $e->getMessage()]);
        }

        return back()->with('success', 'Order cancelled. The parts are ordinary stock now.');
    }
}
