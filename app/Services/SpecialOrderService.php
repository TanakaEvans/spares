<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PurchaseOrderLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\SpecialOrder;
use App\Models\StockLevel;
use App\Support\Books;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ordering a part in for a customer (docs/product/05-service-kits.md §5.7):
 * customer order + deposit → What to order → supplier order → received and kept
 * aside → tell the customer → collected.
 */
class SpecialOrderService
{
    public const ACCOUNT = Books::ORDER_DEPOSITS;

    /** The payment method on the invoice for money that was paid with the order. */
    public const PAID_BEFORE = 'order_deposit';

    private const MONEY = ['cash' => CashPlaces::TILL, 'card' => Books::BANK, 'eft' => Books::BANK];

    public function __construct(
        private readonly SalesQuoteService $orders,
        private readonly StockLedgerService $stock,
        private readonly GlPostingService $gl,
        private readonly CashPlaces $places,
        private readonly SettingsService $settings,
        private readonly PricingService $pricing,
    ) {}

    /** Deposits on orders, lay-bys and jobs that came in on these days: money of that day, not of the day the part was collected. */
    public static function depositsTaken($from, $to, int|array|null $branch): float
    {
        return (float) SpecialOrder::whereNotNull('deposit_method')->fromDay('created_at', $from)->untilDay('created_at', $to)
            ->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->sum('deposit')
            + JobDepositService::taken($from, $to, $branch) + LaybyService::taken($from, $to, $branch);
    }

    /** What we ask for a deposit on this total. */
    public function usualDeposit(float $total, int $branchId): float
    {
        return round($total * (float) $this->settings->get('sales.special_order_deposit_pct', $branchId) / 100, 2);
    }

    /**
     * @param  array  $lines  as for a customer order; what is on the shelf is kept aside now, the rest is ordered
     */
    public function open(Customer $customer, int $branchId, array $lines, float $deposit, ?string $method, ?int $userId): SpecialOrder
    {
        if ($customer->is_walk_in) {
            throw new InvalidArgumentException('Choose the customer first, so we know whom to call when the part is here.');
        }
        if ($deposit > 0 && ! isset(self::MONEY[$method])) {
            throw new InvalidArgumentException('Choose how the deposit was paid.');
        }

        return DB::transaction(function () use ($customer, $branchId, $lines, $deposit, $method, $userId) {
            $left = StockLevel::where('branch_id', $branchId)->whereIn('part_id', array_column($lines, 'part_id'))->lockForUpdate()->get()
                ->mapWithKeys(fn ($l) => [$l->part_id => max(0, (float) $l->qty_available)])->all();
            foreach ($lines as &$l) {
                $here = min((float) $l['qty'], $left[$l['part_id']] ?? 0);
                $left[$l['part_id']] = ($left[$l['part_id']] ?? 0) - $here;
                $l['qty_waiting'] = round((float) $l['qty'] - $here, 2);
            }
            unset($l);
            if (array_sum(array_column($lines, 'qty_waiting')) <= 0) {
                throw new InvalidArgumentException('Everything is on the shelf. Sell it, or keep it aside with a customer order.');
            }
            $order = $this->orders->createOrder($customer, $branchId, $lines, $userId);
            if ($deposit > (float) $order->total_incl + 0.004) {
                throw new InvalidArgumentException('The deposit is more than the order.');
            }
            $special = SpecialOrder::create(['order_id' => $order->id, 'branch_id' => $branchId, 'deposit' => $deposit, 'deposit_method' => $deposit > 0 ? $method : null,
                'deposit_state' => $deposit > 0 ? 'held' : 'none', 'received_by' => $userId]);
            if ($deposit > 0) {
                $this->move($special, self::MONEY[$method], self::ACCOUNT, "Deposit for order {$order->document_number}", $userId);
            }

            return $special;
        });
    }

    /** Lines still to be bought, for *What to order*. */
    public function toOrder(int|array|null $branchId = null): Collection
    {
        return SalesDocumentLine::where('qty_waiting', '>', 0)->whereNotNull('part_id')
            ->whereHas('document', fn ($q) => $q->where('document_type', 'order')->where('status', 'confirmed')->when($branchId, fn ($x) => $x->whereIn('branch_id', (array) $branchId)))
            ->with('document:id,document_number,customer_id,branch_id', 'document.customer:id,name', 'document.branch:id,name', 'part:id,part_number,description')->orderBy('id')->get()
            ->each(function (SalesDocumentLine $l) {
                $l->setAttribute('still_to_buy', round((float) $l->qty_waiting - $this->onItsWay($l->id), 2));
            })->filter(fn ($l) => $l->still_to_buy > 0)->values();
    }

    /** Already on a supplier order for this customer line, in selling units. */
    private function onItsWay(int $lineId): float
    {
        return round((float) PurchaseOrderLine::where('customer_line_id', $lineId)
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['draft', 'submitted', 'confirmed', 'partial']))
            ->get()->sum(fn ($l) => max(0, (float) $l->qty_ordered - (float) $l->qty_received) * (float) $l->buy_factor), 2);
    }

    /** Goods came in on a supplier line that was ordered for a customer: keep them aside. Inside the receiving transaction. */
    public function arrived(PurchaseOrderLine $bought, float $qty): void
    {
        $line = $bought->customer_line_id ? SalesDocumentLine::whereKey($bought->customer_line_id)->lockForUpdate()->first() : null;
        $order = $line?->document;
        if (! $line || $order->status !== 'confirmed' || (float) $line->qty_waiting <= 0 || $line->part_id !== $bought->part_id || $order->branch_id !== $bought->purchaseOrder->branch_id) {
            return; // cancelled meanwhile: the goods are ordinary stock
        }
        $keep = min($qty, (float) $line->qty_waiting);
        $this->stock->reserve($line->part_id, $order->branch_id, $keep);
        $line->update(['qty_waiting' => round((float) $line->qty_waiting - $keep, 2)]);
        if ((float) $order->lines()->sum('qty_waiting') <= 0) {
            $order->special?->update(['status' => 'here', 'here_on' => now()->toDateString()]);
        }
    }

    /** The deposit as a payment on the invoice. */
    public function paidBefore(SalesDocument $order): array
    {
        $s = $order->special;

        return $s?->deposit_state === 'held' ? [['method' => self::PAID_BEFORE, 'amount' => (float) $s->deposit, 'reference' => $order->document_number]] : [];
    }

    public function collected(SalesDocument $order): void
    {
        $s = $order->special;
        $s?->update(['status' => 'collected', 'deposit_state' => $s->deposit_state === 'held' ? 'used' : $s->deposit_state]);
    }

    /** The customer does not want it any more. */
    public function cancel(SpecialOrder $special, bool $giveBack, ?int $userId): void
    {
        DB::transaction(function () use ($special, $giveBack, $userId) {
            $special = SpecialOrder::whereKey($special->id)->lockForUpdate()->firstOrFail();
            $order = $special->order;
            if ($special->deposit_state === 'held') {
                $words = ($giveBack ? 'Deposit given back' : 'Deposit kept').": order {$order->document_number}";
                if ($giveBack) {
                    $money = self::MONEY[$special->deposit_method];
                    if ($money === CashPlaces::TILL) {
                        $this->places->assertEnough($this->places->till(), $special->branch_id, (float) $special->deposit);
                    }
                    $this->move($special, self::ACCOUNT, $money, $words, $userId);
                } else {
                    $this->income($special, $words, $userId);
                }
                $special->update(['deposit_state' => $giveBack ? 'given_back' : 'kept']);
            }
            $order->unsetRelation('special');
            $this->orders->cancelOrder($order, $userId);
        });
    }

    public function notCollected(SpecialOrder $special): bool
    {
        return $special->status === 'here' && $special->here_on->copy()->addDays((int) $this->settings->get('sales.special_order_hold_days', $special->branch_id))->isPast();
    }

    private function move(SpecialOrder $special, string $to, string $from, string $words, ?int $userId): void
    {
        $this->post($special, [
            ['account' => $to, 'debit' => (float) $special->deposit, 'credit' => 0, 'description' => $words],
            ['account' => $from, 'debit' => 0, 'credit' => (float) $special->deposit, 'description' => $words],
        ], $words, $userId);
    }

    /** A deposit the customer loses is income, with VAT inside it. */
    private function income(SpecialOrder $special, string $words, ?int $userId): void
    {
        $this->post($special, $this->lost((float) $special->deposit, self::ACCOUNT, $words), $words, $userId);
    }

    /** Journal lines for customers' money that the shop keeps. */
    public function lost(float $amount, string $account, string $words): array
    {
        $excl = round($amount / (1 + $this->pricing->vatRate() / 100), 2);
        $lines = [
            ['account' => $account, 'debit' => $amount, 'credit' => 0, 'description' => $words],
            ['account' => Books::OTHER_INCOME, 'debit' => 0, 'credit' => $excl, 'description' => $words],
        ];
        if ($amount - $excl > 0.004) {
            $lines[] = ['account' => Books::VAT_OUTPUT, 'debit' => 0, 'credit' => round($amount - $excl, 2), 'description' => 'VAT output'];
        }

        return $lines;
    }

    private function post(SpecialOrder $special, array $lines, string $words, ?int $userId): void
    {
        $this->gl->post(journalType: 'sales', date: now(), description: $words, lines: $lines, reference: $special->order->document_number,
            sourceType: SalesDocument::class, sourceId: $special->order_id, branch: $special->branch_id, userId: $userId, fromSubLedger: true);
    }
}
