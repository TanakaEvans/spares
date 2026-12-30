<?php

namespace App\Services\Portal;

use App\Exceptions\PortalException;
use App\Models\NotificationRoute;
use App\Models\PortalUser;
use App\Models\SalesDocument;
use App\Models\SpecialOrder;
use App\Models\StockLevel;
use App\Models\User;
use App\Notifications\SystemAlert;
use App\Services\AuditLogService;
use App\Services\BranchContext;
use App\Services\CurrencyService;
use App\Services\ExchangeDepositService;
use App\Services\FeatureService;
use App\Services\NotificationRouterService;
use App\Services\SalesQuoteService;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** An order a customer sent from the portal: it waits until the counter says yes. */
class PortalOrders
{
    public const WAITING = 'to_confirm';

    private const MOST_WAITING = 20;

    private const EVENT = 'sales.online_order';

    public function __construct(
        private readonly PortalShop $shop,
        private readonly SalesQuoteService $orders,
        private readonly StockLedgerService $stock,
        private readonly ExchangeDepositService $deposits,
        private readonly FeatureService $features,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  list<array{part_id:int,qty:float}>  $lines
     * @param  float  $seen  the total on their screen; another total means a price changed
     * @param  string  $key  the same order sent twice is saved once
     */
    public function place(PortalUser $from, array $lines, float $seen, string $key, ?string $orderNumber, ?string $note): SalesDocument
    {
        $customer = $from->customer;
        if ($customer->on_hold) {
            throw new PortalException('Your account is on hold, so we cannot take the order here. Please call us.');
        }
        if ($customer->needs_order_number && trim((string) $orderNumber) === '') {
            throw new PortalException('Your company needs an order number on every order. Please fill it in.');
        }
        $qty = [];
        foreach ($lines as $l) {
            $qty[$l['part_id']] = round(($qty[$l['part_id']] ?? 0) + (float) $l['qty'], 2);
        }
        $parts = $this->shop->byId($from, array_keys($qty))->keyBy('id');
        $rows = [];
        foreach ($qty as $id => $many) {
            $part = $parts->get($id) ?? throw new PortalException('A part in your basket is not sold any more. Take it out and send the order again.');
            if ($part['price'] === null) {
                throw new PortalException("{$part['part_number']} has no price here. Please call us for it.");
            }
            if (! $part['by_measure'] && floor($many) !== $many) {
                throw new PortalException("{$part['part_number']} is sold in whole pieces.");
            }
            $rows[] = ['part_id' => $id, 'qty' => $many, 'unit_price' => $part['price'], 'discount_pct' => 0];
        }

        [$order, $new] = DB::transaction(function () use ($from, $customer, $rows, $seen, $key, $orderNumber, $note) {
            $customer->newQuery()->whereKey($customer->id)->lockForUpdate()->first(); // one order of this customer at a time
            if ($done = SalesDocument::where('sale_key', $key)->where('customer_id', $customer->id)->first()) {
                return [$done, false];
            }
            if (SalesDocument::where('customer_id', $customer->id)->where('status', self::WAITING)->count() >= self::MOST_WAITING) {
                throw new PortalException('Many of your orders still wait for our answer. Please call us.');
            }
            $order = $this->orders->createOrder($customer, $from->branch_id, $this->deposits->onLines($rows), null, [
                'status' => self::WAITING, 'portal_user_id' => $from->id, 'from_portal' => true, 'sale_key' => $key, 'order_number' => $orderNumber ?: null, 'notes' => $note ?: null,
            ]);
            if (abs((float) $order->total_incl - $seen) > 0.02) {
                throw new PortalException('A price has changed since you filled your basket. Look at the new total and send it again.');
            }
            $this->audit->record('portal.ordered', $order, null, ['by' => $from->name, 'total' => (float) $order->total_incl], branchId: $order->branch_id);

            return [$order, true];
        });
        if ($new) {
            $this->tell($order, $from);
        }

        return $order;
    }

    /** Yes: keep aside what is here, order what is not. @return list<string> parts we are short of and nobody ordered yet */
    public function accept(SalesDocument $order, User $by): array
    {
        return DB::transaction(function () use ($order, $by) {
            $order = $this->waiting($order);
            $orderIn = $this->features->enabled('sales.special_orders', $order->branch_id);
            $free = StockLevel::where('branch_id', $order->branch_id)->whereIn('part_id', $order->lines->pluck('part_id'))->lockForUpdate()->get()->mapWithKeys(fn ($l) => [$l->part_id => max(0, (float) $l->qty_available)]);
            $short = [];
            foreach ($order->lines as $line) {
                $here = min((float) $line->qty, (float) ($free[$line->part_id] ?? 0));
                $missing = round((float) $line->qty - $here, 2);
                if ($missing > 0 && ! $orderIn) {
                    $short[] = $line->part->part_number;
                    $here = (float) $line->qty; // as with an order taken by phone: promised, and the counter sees it is short
                }
                if ($here > 0) {
                    $this->stock->reserve($line->part_id, $order->branch_id, $here);
                }
                $line->update(['qty_waiting' => $orderIn ? $missing : 0]);
            }
            $order->update(['status' => 'confirmed', 'salesperson_id' => $by->id]);
            if ($orderIn && $order->lines->contains(fn ($l) => (float) $l->qty_waiting > 0)) {
                SpecialOrder::create(['order_id' => $order->id, 'branch_id' => $order->branch_id, 'deposit' => 0, 'deposit_state' => 'none', 'received_by' => $by->id]);
            }
            $this->audit->record('portal.order_accepted', $order, userId: $by->id, branchId: $order->branch_id);

            return $short;
        });
    }

    public function decline(SalesDocument $order, string $reason, ?User $by): void
    {
        DB::transaction(function () use ($order, $reason, $by) {
            $order = $this->waiting($order);
            $order->update(['status' => 'cancelled', 'reason' => $reason, 'salesperson_id' => $by?->id]);
            $this->audit->record($by ? 'portal.order_declined' : 'portal.order_taken_back', $order, note: $reason, userId: $by?->id, branchId: $order->branch_id);
        });
    }

    private function waiting(SalesDocument $order): SalesDocument
    {
        $order = SalesDocument::with('lines.part:id,part_number')->lockForUpdate()->findOrFail($order->id);
        if ($order->document_type !== 'order' || $order->status !== self::WAITING) {
            throw new PortalException("Order {$order->document_number} was answered already.");
        }

        return $order;
    }

    /** A bell for the people who may accept. The order stands, whatever happens here. */
    private function tell(SalesDocument $order, PortalUser $from): void
    {
        try {
            $say = ['title' => 'New online order', 'message' => "{$from->customer->name} ordered for ".app(CurrencyService::class)->say((float) $order->total_incl).'.', 'url' => route('sales.online-orders.index')];
            if (NotificationRoute::where('event_key', self::EVENT)->exists()) {
                app(NotificationRouterService::class)->fire(self::EVENT, $say, $order->branch_id);

                return;
            }
            $branches = app(BranchContext::class);
            User::active()->where('is_support', false)->get()
                ->filter(fn (User $u) => $u->hasRouteAccess('sales.online-orders.accept') && $branches->reaches($u, $order->branch_id))
                ->each(fn (User $u) => $u->notify(new SystemAlert(self::EVENT, config('notification_events')[self::EVENT], $say)));
        } catch (Throwable $e) {
            Log::error('portal.tell_failed', ['order' => $order->id, 'error' => $e->getMessage()]);
        }
    }
}
