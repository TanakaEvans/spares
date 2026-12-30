<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Collection;

/** The only way an order to a supplier becomes *placed* by a person, wherever it was made: the owner's rule is asked here. */
class PlaceOrder
{
    public function __construct(private readonly BusinessRules $rules, private readonly ApprovalService $approvals) {}

    /** Place it, or ask first when the owner's rule says so. False: it waits, and stays a draft. */
    public function place(PurchaseOrder $order, ?User $by): bool
    {
        $total = (float) $order->total;
        if ($this->rules->over('supplier_order', $total, $order->branch_id) && ! $this->rules->passes($by, 'supplier_order', $total, $order->branch_id)) {
            if ($by) {
                $this->approvals->ask('supplier_order', $order->branch_id, "Order {$order->po_number} to {$order->supplier?->name}", $total, $by, $order);
            }

            return false;
        }

        $order->update(['status' => 'submitted']);
        app(RequisitionService::class)->ordered($order);

        return true;
    }

    /**
     * What to tell the person who made these orders.
     *
     * @param  Collection<int, PurchaseOrder>  $orders
     * @return array{0: string, 1: string} kind of message and the words
     */
    public static function say(Collection $orders): array
    {
        $waiting = $orders->where('status', 'draft');
        $placed = $orders->count() - $waiting->count();
        if ($waiting->isEmpty()) {
            return ['success', $placed === 1 ? "Order {$orders->first()->po_number} placed. Print it and give it to the supplier."
                : "{$placed} orders placed. Print each one and give it to the supplier."];
        }
        $numbers = $waiting->pluck('po_number')->join(', ', ' and ');
        $wait = $waiting->count() === 1 ? "Order {$numbers} is large, so it waits for approval. It is placed the moment somebody approves it."
            : "Orders {$numbers} are large, so they wait for approval. Each is placed the moment somebody approves it.";

        return ['warning', $placed === 0 ? $wait : ($placed === 1 ? '1 order placed. ' : "{$placed} orders placed. ").$wait];
    }
}
