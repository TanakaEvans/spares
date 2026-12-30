<?php

namespace App\Services;

use App\Exceptions\LaybyException;
use App\Models\Customer;
use App\Models\Layby;
use App\Models\LaybyPayment;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Support\Books;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lay-bys (docs/modules/02-sales-pos/2.8-layby-management.md). The goods are
 * kept aside at the agreed prices, the money is the customer's (account 2300)
 * until the goods go out, and then there is an invoice for all of it.
 */
class LaybyService
{
    /** The document that holds the goods. It is not a customer order, so no order screen shows it. */
    public const TYPE = 'layby';

    public function __construct(
        private readonly SalesQuoteService $orders,
        private readonly SalesPostingService $sales,
        private readonly SpecialOrderService $deposits,
        private readonly StockLedgerService $stock,
        private readonly GlPostingService $gl,
        private readonly PayWayService $ways,
        private readonly CashPlaces $places,
        private readonly PricingService $pricing,
        private readonly SettingsService $settings,
        private readonly NumberSequenceService $numbers,
    ) {}

    /**
     * @param  list<array>  $lines  as for a customer order; all of it must be on the shelf
     * @param  list<array>  $payments  the deposit, as at the till
     */
    public function open(Customer $customer, int $branchId, array $lines, array $payments, ?string $notes, ?int $userId): Layby
    {
        if ($customer->is_walk_in) {
            throw new LaybyException('Choose the customer first, so we know whose goods these are.');
        }

        return DB::transaction(function () use ($customer, $branchId, $lines, $payments, $notes, $userId) {
            $number = $this->numbers->next('layby', $branchId);
            $goods = $this->orders->createOrder($customer, $branchId, $lines, $userId, ['document_type' => self::TYPE, 'document_number' => $number]);
            $total = (float) $goods->total_incl;
            $paid = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $payments)), 2);
            $least = $this->leastDeposit($total, $branchId);
            if ($paid < $least - 0.004) {
                throw new LaybyException('The deposit must be at least '.number_format($least, 2).'.');
            }
            $layby = Layby::create(['layby_number' => $number, 'customer_id' => $customer->id, 'branch_id' => $branchId, 'document_id' => $goods->id,
                'total' => $total, 'deposit_paid' => 0, 'in_books' => true, 'status' => 'active', 'notes' => $notes]);
            if ($payments !== []) {
                $this->pay($layby, $payments, $userId);
            }

            return $layby;
        });
    }

    public function leastDeposit(float $total, int $branchId): float
    {
        return round($total * (float) $this->settings->get('sales.layby_minimum_deposit_pct', $branchId) / 100, 2);
    }

    /** @param  list<array>  $payments  as at the till */
    public function pay(Layby $layby, array $payments, ?int $userId): Layby
    {
        if ($payments === [] || array_diff(array_column($payments, 'method'), ['cash', 'card', 'eft'])) {
            throw new LaybyException('Choose how the customer pays: a lay-by cannot be paid on account.');
        }

        return DB::transaction(function () use ($layby, $payments, $userId) {
            $layby = $this->hold($layby);
            $rows = $this->ways->read($payments, $layby->branch_id);
            $sum = round(array_sum(array_column($rows, 'amount')), 2);
            if ($sum > $layby->balance() + 0.004) {
                throw new LaybyException('This is more than what is still to pay ('.number_format($layby->balance(), 2).').');
            }
            $this->bringIn($layby, $userId);
            foreach ($rows as $row) {
                $words = "Paid on lay-by {$layby->layby_number}";
                $journal = $this->post($layby, [...$this->ways->ledger([$row], $words, $words),
                    ['account' => Books::LAYBY_DEPOSITS, 'debit' => 0, 'credit' => $row['amount'], 'description' => $words]], $words, $userId);
                $layby->payments()->create(array_intersect_key($this->ways->columns($row), array_flip(['amount', 'method', 'reference', 'pay_way_id', 'currency', 'exchange_rate', 'amount_fc', 'rounding']))
                    + ['paid_on' => now()->toDateString(), 'gl_journal_id' => $journal->id, 'received_by' => $userId]);
            }
            $layby->update(['deposit_paid' => round((float) $layby->deposit_paid + $sum, 2)]);

            return $layby;
        });
    }

    /** Paid up: the customer takes the goods, and this is the moment of the sale. */
    public function handOver(Layby $layby, ?int $userId): SalesDocument
    {
        return DB::transaction(function () use ($layby, $userId) {
            $layby = $this->hold($layby);
            if ($layby->document === null) {
                throw new LaybyException('Put the goods on this lay-by first.');
            }
            if ($layby->balance() > 0) {
                throw new LaybyException('There is still '.number_format($layby->balance(), 2).' to pay. The goods stay here until all of it is paid.');
            }
            $this->bringIn($layby, $userId);
            $layby->update(['status' => 'completed', 'ended_on' => now()->toDateString()]);
            $invoice = $this->sales->postInvoice($layby->customer, $layby->branch_id, $layby->document->lines()->get()->map(fn ($l) => $this->asAgreed($l))->all(),
                [['method' => SpecialOrderService::PAID_BEFORE, 'amount' => (float) $layby->total, 'reference' => $layby->layby_number]], $userId, $layby->document);
            $layby->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    /** The customer stops, or never came back. What the shop does not keep goes back the way it came, the last payment first. */
    public function cancel(Layby $layby, float $keep, ?int $userId): Layby
    {
        return DB::transaction(function () use ($layby, $keep, $userId) {
            $layby = $this->hold($layby);
            $keep = round($keep, 2);
            $back = round((float) $layby->deposit_paid - $keep, 2);
            if ($keep < 0 || $back < 0) {
                throw new LaybyException('The shop cannot keep more than the customer paid.');
            }
            $this->bringIn($layby, $userId);
            foreach ($layby->payments()->with('way.account')->orderByDesc('id')->get() as $payment) {
                if ($back <= 0) {
                    break;
                }
                $part = min($back, (float) $payment->amount);
                $this->giveBack($layby, $payment, $part, $userId);
                $back = round($back - $part, 2);
            }
            if ($keep > 0) {
                $words = "Kept from lay-by {$layby->layby_number}";
                $this->post($layby, $this->deposits->lost($keep, Books::LAYBY_DEPOSITS, $words), $words, $userId);
            }
            if ($goods = $layby->document) {
                foreach ($goods->lines as $line) {
                    $this->stock->releaseReservation($line->part_id, $layby->branch_id, (float) $line->qty);
                }
                $goods->update(['status' => 'cancelled']);
            }
            $layby->update(['status' => 'cancelled', 'kept_amount' => $keep, 'ended_on' => now()->toDateString()]);

            return $layby;
        });
    }

    /**
     * A lay-by made before goods were kept on it gets them now. The agreed total
     * stays: it is shared over the goods in proportion to their prices.
     */
    public function putGoods(Layby $layby, array $lines, ?int $userId): Layby
    {
        return DB::transaction(function () use ($layby, $lines, $userId) {
            $layby = $this->hold($layby);
            if ($layby->document_id !== null) {
                throw new LaybyException('The goods are on this lay-by already.');
            }
            $lines = array_values(array_map(fn (array $l) => $l + ['unit_price' => $this->pricing->priceFor($l['part_id'], $layby->customer)], $lines));
            $maths = array_map(fn (array $l) => $this->pricing->lineMaths($l), $lines);
            $worth = array_sum(array_column($maths, 'line_total_incl'));
            if ($worth <= 0) {
                throw new LaybyException('Choose the goods, with a price.');
            }
            $left = (float) $layby->total;
            foreach ($lines as $i => &$line) {
                $incl = $i === array_key_last($lines) ? $left : round($maths[$i]['line_total_incl'] * (float) $layby->total / $worth, 2);
                $left = round($left - $incl, 2);
                $line = ['discount_pct' => 0, 'fixed' => $own = $this->split($incl, $maths[$i]['vat_rate']), 'unit_price' => round($own['excl'] / $line['qty'], 2)] + $line;
            }
            unset($line);
            $goods = $this->orders->createOrder($layby->customer, $layby->branch_id, $lines, $userId, ['document_type' => self::TYPE, 'document_number' => $layby->layby_number]);
            $this->bringIn($layby, $userId);
            $layby->update(['document_id' => $goods->id]);

            return $layby;
        });
    }

    /** Rows for the cash-up: what came in, and what went back as a minus. */
    public static function ofDay(string $date, int|array|null $branch): Collection
    {
        $cols = ['id', 'method', 'amount', 'received_by', 'pay_way_id', 'currency', 'amount_fc', 'given_back'];

        return self::booked($branch)->onDay('paid_on', $date)->get($cols)
            ->concat(self::money($branch)->where('given_back', '>', 0)->onDay('given_back_on', $date)->get($cols)->each(fn (LaybyPayment $p) => $p->forceFill([
                'amount' => -$p->given_back, 'amount_fc' => $p->amount_fc === null ? null : -self::share($p, (float) $p->given_back)])));
    }

    /** What came in on these days, less what went back. */
    public static function taken($from, $to, int|array|null $branch): float
    {
        return round((float) self::booked($branch)->fromDay('paid_on', $from)->untilDay('paid_on', $to)->sum('amount')
            - (float) self::money($branch)->fromDay('given_back_on', $from)->untilDay('given_back_on', $to)->sum('given_back'), 2);
    }

    private static function money(int|array|null $branch): Builder
    {
        return LaybyPayment::query()->when($branch, fn ($q) => $q->whereHas('layby', fn ($l) => $l->whereIn('branch_id', (array) $branch)));
    }

    /** Payments from before the books knew lay-bys are not takings of their day: that day is counted and closed. */
    private static function booked(int|array|null $branch): Builder
    {
        return self::money($branch)->whereNotNull('gl_journal_id');
    }

    /** That part of a payment in the money it was paid in. */
    private static function share(LaybyPayment $payment, float $part): float
    {
        return round((float) $payment->amount_fc * $part / (float) $payment->amount, 2);
    }

    private function hold(Layby $layby): Layby
    {
        $layby = Layby::whereKey($layby->id)->lockForUpdate()->firstOrFail();
        if ($layby->status !== 'active') {
            throw new LaybyException("Lay-by {$layby->layby_number} is finished.", ['status' => $layby->status]);
        }

        return $layby;
    }

    /**
     * Money of a lay-by made before its payments were booked. Where those notes
     * went nobody can say any more (counted, spent, banked), so it comes in as a
     * debt from before the books; the till is right by its last count.
     */
    private function bringIn(Layby $layby, ?int $userId): void
    {
        if ($layby->in_books) {
            return;
        }
        if (($paid = (float) $layby->deposit_paid) > 0) {
            $words = "Paid earlier on lay-by {$layby->layby_number}";
            $this->post($layby, [['account' => Books::OPENING, 'debit' => $paid, 'credit' => 0, 'description' => $words],
                ['account' => Books::LAYBY_DEPOSITS, 'debit' => 0, 'credit' => $paid, 'description' => $words]], $words, $userId);
        }
        $layby->update(['in_books' => true]);
    }

    private function giveBack(Layby $layby, LaybyPayment $payment, float $part, ?int $userId): void
    {
        $whole = abs($part - (float) $payment->amount) < 0.005;
        $row = ['method' => $payment->method, 'amount' => $part, 'rounding' => $whole ? (float) $payment->rounding : 0.0, 'account' => $payment->way?->account,
            'amount_fc' => $payment->amount_fc === null ? null : self::share($payment, $part), 'change_in_base' => false, 'change_given' => 0];
        if ($payment->method === 'cash') {
            $this->places->assertEnough($row['account'] ?? $this->places->till(), $layby->branch_id, $row['amount_fc'] ?? round($part + $row['rounding'], 2));
        }
        $words = "Given back from lay-by {$layby->layby_number}";
        $out = array_map(fn (array $l) => ['debit' => $l['credit'], 'credit' => $l['debit']] + $l, $this->ways->ledger([$row], $words, $words));
        $this->post($layby, [['account' => Books::LAYBY_DEPOSITS, 'debit' => $part, 'credit' => 0, 'description' => $words], ...$out], $words, $userId);
        $payment->update(['given_back' => $part, 'given_back_on' => now()->toDateString()]);
    }

    /** The customer pays what was agreed, to the cent. If the VAT rate changed meanwhile, the VAT inside it is that of today. */
    private function asAgreed(SalesDocumentLine $line): array
    {
        $carried = $line->carry();
        $rate = $this->pricing->lineMaths(['fixed' => null] + $carried)['vat_rate'];
        $old = (float) $line->vat_rate;
        if (abs($rate - $old) < 0.001) {
            return ['fixed' => ['excl' => (float) $line->line_total_excl, 'vat' => (float) $line->vat_amount,
                'discount' => max(0, round((float) $line->qty * (float) $line->unit_price * (float) $line->discount_pct / 100, 2))]] + $carried;
        }
        $own = $this->split((float) $line->line_total_incl, $rate);

        return ['fixed' => $own, 'discount_pct' => 0, 'unit_price' => round($own['excl'] / (float) $line->qty, 2)] + $carried;
    }

    /** @return array{excl:float, vat:float} */
    private function split(float $incl, float $rate): array
    {
        $excl = round($incl / (1 + $rate / 100), 2);

        return ['excl' => $excl, 'vat' => round($incl - $excl, 2)];
    }

    private function post(Layby $layby, array $lines, string $words, ?int $userId)
    {
        return $this->gl->post(journalType: 'sales', date: now(), description: $words, lines: $lines, reference: $layby->layby_number,
            sourceType: Layby::class, sourceId: $layby->id, branch: $layby->branch_id, userId: $userId, fromSubLedger: true);
    }
}
