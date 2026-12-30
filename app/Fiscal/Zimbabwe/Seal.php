<?php

namespace App\Fiscal\Zimbabwe;

/**
 * The line that is hashed and signed for a receipt and for a day, and the QR
 * code: ZIMRA Fiscal Device Gateway API 7.2, chapters 11 and 13. Pure rules, no
 * database: SealTest compares them with the worked examples of ZIMRA.
 */
class Seal
{
    /** Order of the counters in the day (13.3.1): the numbers of the enum in chapter 5. */
    private const COUNTERS = ['SaleByTax', 'SaleTaxByTax', 'CreditNoteByTax', 'CreditNoteTaxByTax', 'DebitNoteByTax', 'DebitNoteTaxByTax', 'BalanceByMoneyType'];

    private const MONEY = ['Cash', 'Card', 'MobileWallet', 'Coupon', 'Credit', 'BankTransfer', 'Other'];

    /**
     * @param  list<array{id:int, code?:?string, percent:float|int|null, tax:float|string, sales:float|string}>  $taxes
     * @param  string|null  $previousHash  null for the first receipt of the day
     */
    public static function receiptLine(int $deviceId, string $type, string $currency, int $globalNo, string $date, float|string $total, array $taxes, ?string $previousHash): string
    {
        usort($taxes, fn ($a, $b) => [$a['id'], $a['code'] ?? ''] <=> [$b['id'], $b['code'] ?? '']);
        $lines = '';
        foreach ($taxes as $t) {
            $lines .= ($t['code'] ?? '').self::percent($t['percent']).self::cents($t['tax']).self::cents($t['sales']);
        }

        return $deviceId.strtoupper($type).strtoupper($currency).$globalNo.$date.self::cents($total).$lines.($previousHash ?? '');
    }

    /** What ZIMRA's server signs when it takes a receipt (13.2.2). */
    public static function serverReceiptLine(string $deviceSignature, int $receiptId, string $serverDate): string
    {
        return $deviceSignature.$receiptId.$serverDate;
    }

    /** @param list<array{type:string, currency:string, tax_id?:?int, percent?:float|int|null, money?:?string, value:float|string}> $counters */
    public static function dayLine(int $deviceId, int $dayNo, string $openedOn, array $counters): string
    {
        $counters = array_filter($counters, fn ($c) => self::cents($c['value']) !== '0');
        usort($counters, fn ($a, $b) => self::place($a) <=> self::place($b));
        $lines = '';
        foreach ($counters as $c) {
            $lines .= strtoupper($c['type'].$c['currency']).(isset($c['money']) ? strtoupper($c['money']) : self::percent($c['percent'] ?? null)).self::cents($c['value']);
        }

        return $deviceId.$dayNo.$openedOn.$lines;
    }

    public static function hash(string $line): string
    {
        return base64_encode(hash('sha256', $line, true));
    }

    /** The web address in the QR code and, printed as text, the code a customer can type. */
    public static function qr(string $qrUrl, int $deviceId, string $date, int $globalNo, string $signature): array
    {
        $check = strtoupper(substr(md5(base64_decode($signature)), 0, 16));
        [$year, $month, $day] = explode('-', substr($date, 0, 10));

        return [
            'url' => rtrim($qrUrl, '/').'/'.sprintf('%010d', $deviceId).$day.$month.$year.sprintf('%010d', $globalNo).$check,
            'code' => implode('-', str_split($check, 4)),
        ];
    }

    /** Cents as a whole number, worked out on text so that no cent is lost. */
    public static function cents(float|string $amount): string
    {
        return bcmul(is_float($amount) ? number_format($amount, 2, '.', '') : $amount, '100', 0);
    }

    /** 15 → 15.00, 14.5 → 14.50, exempt → nothing. */
    private static function percent(float|int|null $percent): string
    {
        return $percent === null ? '' : number_format((float) $percent, 2, '.', '');
    }

    private static function place(array $c): array
    {
        return [array_search($c['type'], self::COUNTERS, true), $c['currency'], isset($c['money']) ? array_search($c['money'], self::MONEY, true) : ($c['tax_id'] ?? 0)];
    }
}
