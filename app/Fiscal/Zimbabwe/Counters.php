<?php

namespace App\Fiscal\Zimbabwe;

/** The totals of a fiscal day (specification 7.2, chapter 6), counted from its receipts. In cents, so nothing is lost. */
class Counters
{
    private const OF = ['FiscalInvoice' => 'Sale', 'CreditNote' => 'CreditNote', 'DebitNote' => 'DebitNote'];

    /** @var array<string, array{row:array, cents:int}> */
    private array $totals = [];

    /** @param array $receipt as sent to ZIMRA; amounts of a credit note are negative */
    public function add(array $receipt): void
    {
        $of = self::OF[$receipt['receiptType']];
        $currency = $receipt['receiptCurrency'];
        foreach ($receipt['receiptTaxes'] as $t) {
            $tax = ['currency' => $currency, 'tax_id' => $t['taxID'], 'percent' => $t['taxPercent'] ?? null];
            $this->count(['type' => "{$of}ByTax"] + $tax, $t['salesAmountWithTax']);
            $this->count(['type' => "{$of}TaxByTax"] + $tax, $t['taxAmount']);
        }
        foreach ($receipt['receiptPayments'] as $p) {
            $this->count(['type' => 'BalanceByMoneyType', 'currency' => $currency, 'money' => $p['moneyTypeCode']], $p['paymentAmount']);
        }
    }

    /** What is not nothing, for Seal::dayLine(). */
    public function rows(): array
    {
        return array_values(array_map(fn ($t) => $t['row'] + ['value' => bcdiv((string) $t['cents'], '100', 2)], array_filter($this->totals, fn ($t) => $t['cents'] !== 0)));
    }

    /** As closeDay wants them. */
    public function message(): array
    {
        return array_map(fn (array $r) => array_filter([
            'fiscalCounterType' => $r['type'], 'fiscalCounterCurrency' => $r['currency'], 'fiscalCounterTaxPercent' => $r['percent'] ?? null,
            'fiscalCounterTaxID' => $r['tax_id'] ?? null, 'fiscalCounterMoneyType' => $r['money'] ?? null, 'fiscalCounterValue' => (float) $r['value'],
        ], fn ($v) => $v !== null), $this->rows());
    }

    private function count(array $row, float|string $amount): void
    {
        $key = json_encode($row);
        $this->totals[$key] ??= ['row' => $row, 'cents' => 0];
        $this->totals[$key]['cents'] += (int) Seal::cents($amount);
    }
}
