<?php

namespace Tests\Unit\Fiscal;

use App\Fiscal\Zimbabwe\Seal;
use PHPUnit\Framework\TestCase;

/**
 * The worked examples of ZIMRA's specification 7.2, chapters 11 and 13. Credit
 * note 2 and the server signature agree exactly. Credit note 1 and debit note 1
 * were hashed by ZIMRA with a space before the taxes that its rules do not have.
 * Invoices 1 and 2, debit note 2 and the day cannot be repeated from the printed
 * text; the test environment of ZIMRA decides (tasks 23, 23.6).
 */
class SealTest extends TestCase
{
    private const BEFORE = 'hNVJXP/ACOiE8McD3pKsDlqBXpuaUqQOfPnMyfZWI9k=';

    public function test_a_receipt_as_zimra_reckons_it(): void
    {
        $taxes = [['id' => 3, 'percent' => 14.5, 'tax' => -3.0, 'sales' => -23.0], ['id' => 1, 'percent' => null, 'tax' => 0.0, 'sales' => -7.0], ['id' => 2, 'percent' => 0, 'tax' => 0.0, 'sales' => -10.0]];
        $line = Seal::receiptLine(322, 'CreditNote', 'usd', 85, '2020-09-19T09:23:07', -40.35, $taxes, self::BEFORE);
        $this->assertSame('322CREDITNOTEUSD852020-09-19T09:23:07-40350-7000.000-100014.50-300-2300'.self::BEFORE, $line);
        $this->assertSame('F9/QB0vhxQlEF2nk+oebwP8V+qBcNlOFvoTeE/1QxPc=', Seal::hash($line));
        $this->assertStringEndsWith('-300-2300', Seal::receiptLine(322, 'CreditNote', 'USD', 85, '2020-09-19T09:23:07', -40.35, $taxes, null), 'the first of a day has nothing before it');
    }

    public function test_tax_codes_and_the_examples_with_a_space(): void
    {
        $taxes = fn (int $s, string $last) => [
            ['id' => 3, 'code' => 'C', 'percent' => 15, 'tax' => $s * 150.0, 'sales' => $s * 1150.0], ['id' => 3, 'code' => $last, 'percent' => 15, 'tax' => $s * 300.0, 'sales' => $s * 2300.0],
            ['id' => 2, 'code' => 'B', 'percent' => 0, 'tax' => 0.0, 'sales' => $s * 3500.0], ['id' => 1, 'code' => 'A', 'percent' => null, 'tax' => 0.0, 'sales' => $s * 2500.0],
        ];
        foreach ([['CreditNote', -1, 'Wu21g3N0fPIa67pnAp+FZkaEfBiv696B+4QoJCWRIcY='], ['DebitNote', 1, 'PHcormpq5Ppb/6Quh8iOY3bDq4B4cPW5hsENb65iK/I=']] as [$type, $s, $hash]) {
            $line = Seal::receiptLine(321, $type, 'ZWL', 432, '2020-09-19T15:43:12', $s * 9450.0, $taxes($s, 'D'), self::BEFORE);
            $this->assertSame($hash, Seal::hash(str_replace('945000A', '945000 A', $line)));
        }
    }

    public function test_the_signature_of_zimras_server(): void
    {
        $signature = 'YyXTSizBBrMjMk4VQL+sCNr+2AC6aQbDAn9JMV2rk3yJ6MDZwie0wqQW3oisNWrMkeZsuAyFSnFkU2A+pKm91sOHVdjeRBebjQgAQQIMTCVIcYrx+BizQ7Ib9iCdsVI+Jel2nThqQiQzfRef6EgtgsaIAN+PV55xSrHvPkIe+Bc=';
        $this->assertSame('JQoIo/AgOsvm+PUQpvlQ/U7YMei3m/jbygNrBVfz6Sg=', Seal::hash(Seal::serverReceiptLine($signature, 48377, '2019-09-19T15:43:12')));
    }

    public function test_a_day_counts_only_what_is_not_nothing_in_the_right_order(): void
    {
        $tax = fn (string $type, string $currency, int $id, ?float $percent, float $value) => ['type' => $type, 'currency' => $currency, 'tax_id' => $id, 'percent' => $percent, 'value' => $value];
        $money = fn (string $currency, string $money, float $value) => ['type' => 'BalanceByMoneyType', 'currency' => $currency, 'money' => $money, 'value' => $value];
        $line = Seal::dayLine(321, 84, '2019-09-23', [
            $money('ZWL', 'Card', 15000), $money('ZWL', 'Cash', 20000), $money('USD', 'Cash', 37), $money('USD', 'Card', 0),
            $tax('SaleTaxByTax', 'ZWL', 4, 15, 2300), $tax('SaleByTax', 'ZWL', 4, 15, 12), $tax('SaleByTax', 'ZWL', 2, 0, 12000), $tax('SaleByTax', 'ZWL', 1, null, 23000), $tax('SaleByTax', 'USD', 3, 14.5, 25),
        ]);
        $this->assertSame('321842019-09-23SALEBYTAXUSD14.502500SALEBYTAXZWL2300000SALEBYTAXZWL0.001200000SALEBYTAXZWL15.001200SALETAXBYTAXZWL15.00230000'
            .'BALANCEBYMONEYTYPEUSDCASH3700BALANCEBYMONEYTYPEZWLCASH2000000BALANCEBYMONEYTYPEZWLCARD1500000', $line);
    }

    public function test_the_qr_code(): void
    {
        $signature = base64_encode('any signature');
        $check = strtoupper(substr(md5('any signature'), 0, 16));
        $qr = Seal::qr('https://invoice.zimra.co.zw', 322, '2023-04-04T10:00:00', 1332, $signature);
        $this->assertSame("https://invoice.zimra.co.zw/0000000322040420230000001332{$check}", $qr['url']);
        $this->assertSame(implode('-', str_split($check, 4)), $qr['code']);
    }

    public function test_no_cent_is_lost(): void
    {
        foreach ([[0.05, '5'], [19.99, '1999'], [-1.15, '-115'], [1000000.01, '100000001'], [0.0, '0']] as [$amount, $cents]) {
            $this->assertSame($cents, Seal::cents($amount));
        }
        $this->assertSame('1235', Seal::cents('12.35'));
    }
}
