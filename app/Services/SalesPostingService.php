<?php

namespace App\Services;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\CreditLimitExceededException;
use App\Exceptions\CustomerOnHoldException;
use App\Exceptions\NoOpenPeriodException;
use App\Fiscal\FiscalDocuments;
use App\Models\Customer;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The revenue engine (Modules 2.1/2.4/2.5, order-to-cash workflow).
 * Invoices post atomically: gapless number, stock SALE at AVCO,
 * GL (till/bank/debtors ← revenue + VAT output; COGS ← inventory).
 * Credit notes reverse against the original invoice only.
 */
class SalesPostingService
{
    public function __construct(
        private readonly StockLedgerService $stock,
        private readonly GlPostingService $gl,
        private readonly NumberSequenceService $sequences,
        private readonly PricingService $pricing,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @param  array  $lines  [['part_id'=>, 'qty'=>, 'unit_price'=>excl, 'discount_pct'=>0], …]
     * @param  array  $payments  [['method'=>cash|card|eft|account, 'amount'=>, 'tendered'=>?, 'reference'=>?], …]
     *                           A line may also carry the kit it belongs to (KitService::explode) and an exchange deposit (`deposit_unit`, `old_unit_in`).
     * @param  array{number?:string,at?:Carbon,vat_rate?:float}  $slip  a sale that already happened without internet: the slip's own number, day and
     *                                                                  VAT are kept, each line carries its excl and vat, and stock may go below zero
     */
    public function postInvoice(
        Customer $customer,
        int $branchId,
        array $lines,
        array $payments,
        ?int $userId = null,
        ?SalesDocument $parentOrder = null,
        array $attributes = [],
        array $slip = [],
    ): SalesDocument {
        if ($lines === []) {
            throw new InvalidArgumentException('An invoice needs at least one line.');
        }

        // Totals first (validation before any writes).
        $computed = [];
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $vatTotal = 0.0;

        foreach ($lines as $line) {
            $maths = $this->pricing->lineMaths($line, $slip['vat_rate'] ?? null);
            if ($slip !== []) {
                $maths = $this->asOnTheSlip($maths, $line);
            }
            $computed[] = $maths;
        }
        $computed = $slip === [] ? $this->pricing->settle($computed) : $computed; // a slip stays as the customer has it
        $subtotal = round(array_sum(array_column($computed, 'line_total_excl')), 2);
        $discountTotal = round(array_sum(array_column($computed, 'discount_amount')), 2);
        $vatTotal = round(array_sum(array_column($computed, 'vat_amount')), 2);
        $computed = array_map(null, array_values($lines), $computed);

        $deposits = ExchangeDepositService::total($lines);
        $total = round($subtotal + $vatTotal + $deposits, 2);

        $ways = app(PayWayService::class);
        $payments = $ways->read($payments, $branchId, $slip !== []);
        $paymentsTotal = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $payments)), 2);
        if (abs($paymentsTotal - $total) > 0.009) {
            throw new InvalidArgumentException(
                sprintf('Payments (%.2f) must equal the invoice total (%.2f).', $paymentsTotal, $total)
            );
        }

        // Credit checks for any on-account portion (Module 5.3).
        $accountAmount = round(array_sum(array_map(
            fn ($p) => $p['method'] === 'account' ? (float) $p['amount'] : 0,
            $payments
        )), 2);

        if ($accountAmount > 0 && ! $customer->sister_company_id) {
            app(BusinessRules::class)->assertNotTooLate($customer);
            if ($customer->is_walk_in || $customer->type === 'cash') {
                throw new InvalidArgumentException('The walk-in Cash Customer cannot buy on account.');
            }
            if ($customer->on_hold) {
                throw new CustomerOnHoldException($customer->name, $customer->hold_reason);
            }
            $balance = $customer->arBalance();
            if ($balance + $accountAmount > (float) $customer->credit_limit + 0.009) {
                throw new CreditLimitExceededException(
                    $customer->name, (float) $customer->credit_limit, $balance, $accountAmount
                );
            }
        }

        return DB::transaction(function () use ($ways, $customer, $branchId, $computed, $lines, $payments, $userId, $parentOrder, $subtotal, $discountTotal, $vatTotal, $total, $deposits, $accountAmount, $attributes, $slip) {
            $invoice = SalesDocument::create($attributes + $ways->documentCurrency($payments) + [
                'document_number' => $slip['number'] ?? $this->sequences->next('invoice', $branchId),
                'document_type' => 'invoice',
                'status' => 'posted',
                'customer_id' => $customer->id,
                'branch_id' => $branchId,
                'salesperson_id' => $userId,
                'document_date' => ($slip['at'] ?? now())->toDateString(),
                'parent_id' => $parentOrder?->id,
                'subtotal_excl' => $subtotal,
                'discount_amount' => $discountTotal,
                'vat_amount' => $vatTotal,
                'deposits_total' => $deposits,
                'total_incl' => $total,
                'posted_at' => now(),
            ]);

            $cogsTotal = 0.0;

            foreach ($computed as [$line, $maths]) {
                // If fulfilling an order, release its reservation first.
                if ($parentOrder !== null) {
                    $this->stock->releaseReservation((int) $line['part_id'], $branchId, (float) ($line['qty_kept'] ?? $line['qty']));
                }

                $entry = $this->stock->post(
                    (int) $line['part_id'],
                    $branchId,
                    'SALE',
                    (float) $line['qty'],
                    null,
                    SalesDocument::class,
                    $invoice->id,
                    null,
                    $userId,
                    mayGoBelowZero: $slip !== [],
                );

                $unitCost = (float) $entry->unit_cost;
                $cogsTotal += round((float) $line['qty'] * $unitCost, 2);

                $invoice->lines()->create([
                    'part_id' => $line['part_id'],
                    'description' => $line['description'] ?? Part::find($line['part_id'])->description,
                    'qty' => $line['qty'],
                    'unit_price' => $line['unit_price'],
                    'discount_pct' => $line['discount_pct'] ?? 0,
                    'vat_rate' => $maths['vat_rate'],
                    'vat_type' => $maths['vat_type'],
                    'vat_amount' => $maths['vat_amount'],
                    'line_total_excl' => $maths['line_total_excl'],
                    'line_total_incl' => $maths['line_total_incl'],
                    'unit_cost' => $unitCost,
                    'deposit_unit' => ($line['old_unit_in'] ?? false) ? 0 : ($line['deposit_unit'] ?? 0),
                ] + array_intersect_key($line, array_flip(['kit_id', 'kit_ref', 'kit_name', 'kit_swapped'])));
            }
            app(ExchangeDepositService::class)->hold($invoice, $lines);

            foreach ($payments as $payment) {
                $invoice->payments()->create($ways->columns($payment) + ['received_by' => $userId]);
            }

            // GL: money in by method; revenue + VAT out; COGS.
            $glLines = $ways->ledger($payments, 'Cash sale', 'Card/EFT sale');
            if ($accountAmount > 0) {
                $glLines[] = ['account' => Books::DEBTORS, 'debit' => $accountAmount, 'credit' => 0, 'description' => 'On account'];
            }
            $order = round(array_sum(array_map(fn ($p) => $p['method'] === SpecialOrderService::PAID_BEFORE ? (float) $p['amount'] : 0, $payments)), 2);
            if ($order > 0) {
                $glLines[] = $parentOrder?->document_type === LaybyService::TYPE
                    ? ['account' => Books::LAYBY_DEPOSITS, 'debit' => $order, 'credit' => 0, 'description' => 'Paid on lay-by']
                    : ['account' => SpecialOrderService::ACCOUNT, 'debit' => $order, 'credit' => 0, 'description' => 'Deposit paid with the order'];
            }
            if ($deposits > 0) {
                $glLines[] = ['account' => ExchangeDepositService::ACCOUNT, 'debit' => 0, 'credit' => $deposits, 'description' => 'Exchange deposits'];
            }
            $glLines[] = ['account' => Books::PARTS_SALES, 'debit' => 0, 'credit' => $subtotal, 'description' => 'Parts revenue'];
            if ($vatTotal > 0) {
                $glLines[] = ['account' => Books::VAT_OUTPUT, 'debit' => 0, 'credit' => $vatTotal, 'description' => 'VAT output'];
            }
            if ($cogsTotal > 0) {
                $glLines[] = ['account' => Books::COST_OF_SALES, 'debit' => $cogsTotal, 'credit' => 0, 'description' => 'Cost of sales'];
                $glLines[] = ['account' => Books::STOCK, 'debit' => 0, 'credit' => $cogsTotal, 'description' => 'Stock sold'];
            }

            $journal = $this->gl->post(
                journalType: 'sales',
                date: $this->bookDate($slip['at'] ?? null),
                description: "Invoice {$invoice->document_number} — {$customer->name}",
                lines: $glLines,
                reference: $invoice->document_number,
                sourceType: SalesDocument::class,
                sourceId: $invoice->id,
                branch: $branchId,
                userId: $userId,
                fromSubLedger: true,
                shift: $slip === [] ? true : (app(TillShiftService::class)->at($userId, $branchId, $slip['at'] ?? now()) ?? false),
            );

            $invoice->update(['gl_journal_id' => $journal->id]);

            if ($parentOrder !== null) {
                $parentOrder->update(['status' => 'invoiced']);
            }

            app(LoyaltyService::class)->earn($invoice);
            app(ExceptionAlerts::class)->sold($invoice);
            app(FiscalDocuments::class)->seal($invoice);

            return $invoice->fresh(['lines', 'payments']);
        });
    }

    /**
     * Cash back in the money it was paid in, at the rate of the sale. That money
     * is worth today's rate in the books; the difference is exchange profit or loss.
     */
    private function refund(SalesDocument $invoice, float $total): array
    {
        $till = $invoice->currency ? app(PayWayService::class)->tillFor($invoice->currency) : null;
        if ($till === null) {
            return [['account' => Books::TILL, 'debit' => 0, 'credit' => $total, 'description' => 'Cash refund']];
        }
        $back = round($total * (float) $invoice->exchange_rate, 2);
        app(CashPlaces::class)->assertEnough($till, $invoice->branch_id, $back);
        $worth = round($back / app(CurrencyService::class)->rateFor($invoice->currency), 2);
        $lines = [['account' => $till, 'debit' => 0, 'credit' => $worth, 'description' => 'Cash refund', 'fc' => $back]];
        if (($profit = round($total - $worth, 2)) != 0.0) {
            $lines[] = ['account' => Books::EXCHANGE, 'debit' => max(0, -$profit), 'credit' => max(0, $profit), 'description' => 'The rate changed since the sale'];
        }

        return $lines;
    }

    /** The customer holds the slip, so its cents count, as long as they are ours give or take rounding. */
    private function asOnTheSlip(array $maths, array $line): array
    {
        if (abs($maths['line_total_excl'] - $line['excl']) > 0.02 || abs($maths['vat_amount'] - $line['vat']) > 0.02) {
            throw new InvalidArgumentException('The amounts on the slip do not add up. Look at it with the cashier.');
        }

        return ['line_total_excl' => $line['excl'], 'vat_amount' => $line['vat'], 'line_total_incl' => round($line['excl'] + $line['vat'], 2)] + $maths;
    }

    /** The day it was sold, or today when that month is closed. */
    private function bookDate(?Carbon $at): Carbon
    {
        if ($at === null) {
            return now();
        }
        try {
            $this->gl->openPeriodFor($at);

            return $at;
        } catch (ClosedPeriodException|NoOpenPeriodException) {
            return now();
        }
    }

    /** Invoice a confirmed customer order at its agreed prices, releasing the stock kept aside. */
    public function invoiceOrder(SalesDocument $order, array $payments, ?int $userId = null): SalesDocument
    {
        $rows = $order->lines()->get();
        if ($rows->contains(fn ($l) => (float) $l->qty_waiting > 0)) {
            throw new InvalidArgumentException('Some parts of this order have not come in yet.');
        }

        return DB::transaction(function () use ($order, $rows, $payments, $userId) {
            $special = app(SpecialOrderService::class);
            $invoice = $this->postInvoice($order->customer, $order->branch_id, $rows->map->carry()->all(), [...$special->paidBefore($order), ...$payments], $userId, $order);
            $special->collected($order);

            return $invoice;
        });
    }

    /**
     * Credit note against an invoice (Module 2.5): qty caps, restock,
     * VAT reversed at the ORIGINAL line rate.
     *
     * @param  array  $lines  [['line_id'=>invoice line, 'qty'=>, 'restock'=>true], …]
     */
    public function postCreditNote(
        SalesDocument $invoice,
        array $lines,
        string $mode, // refund_cash | account
        string $reason,
        ?int $userId = null,
    ): SalesDocument {
        if ($invoice->document_type !== 'invoice' || $invoice->status !== 'posted') {
            throw new InvalidArgumentException('Returns can only be raised against posted invoices.');
        }
        if (! in_array($mode, ['refund_cash', 'account'], true)) {
            throw new InvalidArgumentException('Invalid credit mode.');
        }
        if ($lines === []) {
            throw new InvalidArgumentException('A return needs at least one line.');
        }

        $invoiceLines = $invoice->lines()->get()->keyBy('id');

        foreach ($lines as $line) {
            $orig = $invoiceLines[$line['line_id']] ?? null;
            if ($orig === null) {
                throw new InvalidArgumentException('Credit line does not belong to this invoice.');
            }
            $remaining = (float) $orig->qty - (float) $orig->qty_credited;
            if ((float) $line['qty'] > $remaining + 0.001) {
                throw new InvalidArgumentException(
                    "Cannot credit {$line['qty']} of {$orig->description} — only {$remaining} remains creditable."
                );
            }
        }

        return DB::transaction(function () use ($invoice, $lines, $invoiceLines, $mode, $reason, $userId) {
            $subtotal = 0.0;
            $vatTotal = 0.0;
            $restockValue = 0.0;

            $credit = SalesDocument::create([
                'document_number' => $this->sequences->next('credit_note', $invoice->branch_id),
                'document_type' => 'credit_note',
                'status' => 'posted',
                'customer_id' => $invoice->customer_id,
                'branch_id' => $invoice->branch_id,
                'salesperson_id' => $userId,
                'document_date' => now()->toDateString(),
                'parent_id' => $invoice->id,
                'credit_mode' => $mode,
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->exchange_rate,
                'reason' => $reason,
                'posted_at' => now(),
            ]);

            $shares = $this->pricing->settle(array_map(function (array $line) use ($invoiceLines) {
                $orig = $invoiceLines[$line['line_id']];
                $ratio = (float) $line['qty'] / (float) $orig->qty;
                [$excl, $vat] = [round((float) $orig->line_total_excl * $ratio, 2), round((float) $orig->vat_amount * $ratio, 2)];

                return ['vat_rate' => (float) $orig->vat_rate, 'line_total_excl' => $excl, 'vat_amount' => $vat, 'line_total_incl' => round($excl + $vat, 2)];
            }, array_values($lines)));

            foreach (array_values($lines) as $i => $line) {
                $orig = $invoiceLines[$line['line_id']];
                $qty = (float) $line['qty'];
                [$excl, $vat] = [$shares[$i]['line_total_excl'], $shares[$i]['vat_amount']];

                $credit->lines()->create([
                    'part_id' => $orig->part_id,
                    'description' => $orig->description,
                    'qty' => $qty,
                    'unit_price' => $orig->unit_price,
                    'discount_pct' => $orig->discount_pct,
                    'vat_rate' => $orig->vat_rate, // ORIGINAL rate — returns-and-credits.md
                    'vat_type' => $orig->vat_type,
                    'vat_amount' => $vat,
                    'line_total_excl' => $excl,
                    'line_total_incl' => round($excl + $vat, 2),
                    'unit_cost' => $orig->unit_cost,
                    'source_line_id' => $orig->id,
                ]);

                $subtotal += $excl;
                $vatTotal += $vat;

                if ($line['restock'] ?? true) {
                    $this->stock->post(
                        $orig->part_id, $invoice->branch_id, 'RETURN_IN',
                        $qty, (float) $orig->unit_cost,
                        SalesDocument::class, $credit->id, $reason, $userId,
                    );
                    $restockValue += round($qty * (float) $orig->unit_cost, 2);
                }

                $orig->update(['qty_credited' => (float) $orig->qty_credited + $qty]);
            }

            $total = round($subtotal + $vatTotal, 2);
            $credit->update([
                'subtotal_excl' => $subtotal,
                'vat_amount' => $vatTotal,
                'total_incl' => $total,
            ]);

            // GL reversal.
            $glLines = [
                ['account' => Books::SALES_RETURNS, 'debit' => $subtotal, 'credit' => 0, 'description' => 'Sales return'],
            ];
            if ($vatTotal > 0) {
                $glLines[] = ['account' => Books::VAT_OUTPUT, 'debit' => $vatTotal, 'credit' => 0, 'description' => 'VAT output reversal'];
            }
            array_push($glLines, ...($mode === 'refund_cash' ? $this->refund($invoice, $total)
                : [['account' => Books::DEBTORS, 'debit' => 0, 'credit' => $total, 'description' => 'Credit to account']]));
            if ($restockValue > 0) {
                $glLines[] = ['account' => Books::STOCK, 'debit' => $restockValue, 'credit' => 0, 'description' => 'Stock returned'];
                $glLines[] = ['account' => Books::COST_OF_SALES, 'debit' => 0, 'credit' => $restockValue, 'description' => 'COGS reversal'];
            }

            $journal = $this->gl->post(
                journalType: 'sales',
                date: now(),
                description: "Credit note {$credit->document_number} against {$invoice->document_number}",
                lines: $glLines,
                reference: $credit->document_number,
                sourceType: SalesDocument::class,
                sourceId: $credit->id,
                branch: $invoice->branch_id,
                userId: $userId,
                fromSubLedger: true,
            );

            $credit->update(['gl_journal_id' => $journal->id]);

            app(LoyaltyService::class)->takeBack($credit, $invoice);
            app(ExceptionAlerts::class)->refunded($credit);
            app(FiscalDocuments::class)->seal($credit);

            return $credit->fresh('lines');
        });
    }
}
