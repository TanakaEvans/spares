<?php

namespace App\Services;

use App\Models\ExchangeDeposit;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Support\Books;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Exchange deposits (docs/product/05-service-kits.md §5.6): money held until the
 * customer brings the old battery, starter or caliper. It is owed back, so it is
 * never a sale and carries no VAT while it is held.
 */
class ExchangeDepositService
{
    public const ACCOUNT = Books::EXCHANGE_DEPOSITS;

    private const INCOME = Books::OTHER_INCOME;

    public function __construct(
        private readonly GlPostingService $gl,
        private readonly CashPlaces $places,
        private readonly PricingService $pricing,
        private readonly FeatureService $features,
        private readonly SettingsService $settings,
        private readonly NumberSequenceService $sequences,
    ) {}

    /** Put the deposit of each part on its line. */
    public function onLines(array $lines): array
    {
        if (! $this->features->enabled('sales.cores')) {
            return $lines;
        }
        $amounts = Part::whereIn('id', array_column($lines, 'part_id'))->where('deposit_amount', '>', 0)->pluck('deposit_amount', 'id');

        return array_map(fn (array $l) => ['deposit_unit' => (float) ($amounts[$l['part_id']] ?? 0)] + $l, $lines);
    }

    /** What the customer pays on top; nothing for an old unit that came in with the sale. */
    public static function total(array $lines): float
    {
        return round(array_sum(array_map(fn ($l) => ($l['old_unit_in'] ?? false) ? 0 : round((float) ($l['deposit_unit'] ?? 0) * (float) $l['qty'], 2), $lines)), 2);
    }

    /** Remember what is held for this invoice, and the old units that came in with it. Inside the invoice's transaction. */
    public function hold(SalesDocument $invoice, array $lines): void
    {
        foreach ($lines as $l) {
            if ((float) ($l['deposit_unit'] ?? 0) <= 0) {
                continue;
            }
            $in = (bool) ($l['old_unit_in'] ?? false);
            ExchangeDeposit::create([
                'branch_id' => $invoice->branch_id, 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'part_id' => $l['part_id'], 'qty' => $l['qty'],
                'unit_amount' => $l['deposit_unit'], 'amount' => $in ? 0 : round((float) $l['deposit_unit'] * (float) $l['qty'], 2),
                'status' => $in ? 'returned' : 'held', 'unit_in_on' => $in ? now()->toDateString() : null,
            ]);
        }
    }

    /**
     * The old unit came in: give the money back in cash, or take it off the account.
     * It is a credit note with no goods on it, so the customer's balance and the books stay equal.
     */
    public function giveBack(ExchangeDeposit $deposit, string $mode, ?int $userId): SalesDocument
    {
        if (! in_array($mode, ['refund_cash', 'account'], true)) {
            throw new InvalidArgumentException('Choose how the deposit is given back.');
        }

        return DB::transaction(function () use ($deposit, $mode, $userId) {
            $deposit = $this->lock($deposit);
            $invoice = $deposit->invoice;
            if ($mode === 'account' && ($invoice->customer->is_walk_in || $invoice->customer->type === 'cash')) {
                throw new InvalidArgumentException('This customer has no account. Give the deposit back in cash.');
            }
            $amount = (float) $deposit->amount;
            if ($mode === 'refund_cash') {
                $this->places->assertEnough($this->places->till(), $deposit->branch_id, $amount);
            }
            $credit = SalesDocument::create([
                'document_number' => $this->sequences->next('credit_note', $deposit->branch_id), 'document_type' => 'credit_note', 'status' => 'posted',
                'customer_id' => $deposit->customer_id, 'branch_id' => $deposit->branch_id, 'salesperson_id' => $userId, 'document_date' => now()->toDateString(),
                'parent_id' => $invoice->id, 'credit_mode' => $mode, 'reason' => "Old unit brought back: {$deposit->part->part_number}",
                'deposits_total' => $amount, 'total_incl' => $amount, 'posted_at' => now(),
            ]);
            $journal = $this->gl->post(journalType: 'sales', date: now(), description: "Deposit given back {$credit->document_number} for {$invoice->document_number}", lines: [
                ['account' => self::ACCOUNT, 'debit' => $amount, 'credit' => 0, 'description' => 'Exchange deposit given back'],
                ['account' => $mode === 'refund_cash' ? CashPlaces::TILL : Books::DEBTORS, 'debit' => 0, 'credit' => $amount, 'description' => $mode === 'refund_cash' ? 'Cash given back' : 'Credit to account'],
            ], reference: $credit->document_number, sourceType: SalesDocument::class, sourceId: $credit->id, branch: $deposit->branch_id, userId: $userId, fromSubLedger: true);
            $credit->update(['gl_journal_id' => $journal->id]);
            $deposit->update(['status' => 'returned', 'credit_note_id' => $credit->id, 'unit_in_on' => now()->toDateString(), 'closed_by' => $userId]);

            return $credit;
        });
    }

    /** The old unit never came: the money becomes ours, and VAT is due on it from that day. */
    public function keep(ExchangeDeposit $deposit, ?int $userId): void
    {
        DB::transaction(function () use ($deposit, $userId) {
            $deposit = $this->lock($deposit);
            if ($this->tooEarly($deposit)) {
                throw new InvalidArgumentException('It is too early to keep this deposit. The customer still has time to bring the old unit.');
            }
            $journal = $this->income((float) $deposit->amount, self::ACCOUNT, "Exchange deposit kept: {$deposit->invoice->document_number}", $deposit, $userId);
            $deposit->update(['status' => 'released', 'gl_journal_id' => $journal->id, 'closed_by' => $userId]);
        });
    }

    public function tooEarly(ExchangeDeposit $deposit): bool
    {
        return $deposit->created_at->copy()->addDays((int) $this->settings->get('sales.deposit_expiry_days'))->isFuture();
    }

    /**
     * Old units go to the supplier or the scrap dealer; money paid for them comes into the till or the bank.
     *
     * @param  Collection<int, ExchangeDeposit>  $units
     */
    public function sendOff(Collection $units, string $to, float $money, string $into, ?int $userId): void
    {
        if ($units->isEmpty()) {
            throw new InvalidArgumentException('Choose the old units first.');
        }
        DB::transaction(function () use ($units, $to, $money, $into, $userId) {
            $rows = ExchangeDeposit::whereIn('id', $units->pluck('id'))->lockForUpdate()->get();
            if ($rows->contains(fn ($d) => $d->unit_in_on === null || $d->unit_out_on !== null)) {
                throw new InvalidArgumentException('Some of these were already sent. Look at the list again.');
            }
            if ($rows->pluck('branch_id')->unique()->count() > 1) {
                throw new InvalidArgumentException('Send the old units of one branch at a time.');
            }
            if ($money > 0) {
                $this->income($money, $into === 'cash' ? CashPlaces::TILL : Books::BANK, "Old units sold to {$to}", $rows->first(), $userId);
            }
            ExchangeDeposit::whereIn('id', $rows->pluck('id'))->update(['unit_out_on' => now()->toDateString(), 'unit_out_to' => $to]);
        });
    }

    /** Money that is earned besides selling: VAT is inside it. */
    public function income(float $amount, string $from, string $words, ExchangeDeposit $source, ?int $userId)
    {
        $rate = $this->pricing->vatRate();
        $excl = round($amount / (1 + $rate / 100), 2);
        $lines = [
            ['account' => $from, 'debit' => $amount, 'credit' => 0, 'description' => $words],
            ['account' => self::INCOME, 'debit' => 0, 'credit' => $excl, 'description' => $words],
        ];
        if ($amount - $excl > 0.004) {
            $lines[] = ['account' => Books::VAT_OUTPUT, 'debit' => 0, 'credit' => round($amount - $excl, 2), 'description' => 'VAT output'];
        }

        return $this->gl->post(journalType: 'sales', date: now(), description: $words, lines: $lines, reference: $source->invoice->document_number,
            sourceType: ExchangeDeposit::class, sourceId: $source->id, branch: $source->branch_id, userId: $userId, fromSubLedger: true);
    }

    private function lock(ExchangeDeposit $deposit): ExchangeDeposit
    {
        $deposit = ExchangeDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
        if ($deposit->status !== 'held') {
            throw new InvalidArgumentException('This deposit was already given back or kept.');
        }

        return $deposit;
    }
}
