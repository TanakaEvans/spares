<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Services\CountryService;
use App\Services\DocumentStampService;

/**
 * What is printed on a fiscal receipt, invoice, return and day report
 * (ZIMRA specification 7.2, chapter 10). The figures come from the signed
 * message, never from our own document, so paper and tax office are the same.
 */
class FiscalPaper
{
    private const MONEY = ['MobileWallet' => 'Mobile wallet', 'BankTransfer' => 'Bank transfer'];

    public function __construct(private readonly CountryService $country) {}

    public function receipt(FiscalReceipt $receipt): array
    {
        $receipt->loadMissing('device', 'day', 'original.device');
        [$m, $was] = [$receipt->message, $receipt->original];
        $buyer = $m['buyerData'] ?? null;

        return [
            'seller' => $this->seller($receipt->device),
            'title' => $was ? 'CREDIT NOTE' : (empty($receipt->device->config['vatNumber']) ? 'FISCAL INVOICE' : 'FISCAL TAX INVOICE'),
            'buyer' => $buyer ? ['name' => $buyer['buyerRegisterName'], 'tin' => $buyer['buyerTIN'], 'vat' => $buyer['VATNumber'] ?? null] : null,
            'number' => $receipt->counter.'/'.$receipt->global_no,
            'day' => $receipt->day->day_no,
            'reference' => $receipt->invoice_no,
            'serial' => $receipt->device->serial_no,
            'device' => $receipt->device->device_no,
            'at' => $receipt->sealed_at->format('d/m/y H:i'),
            'original' => $was ? ['serial' => $was->device->serial_no, 'number' => $was->global_no, 'at' => $was->sealed_at->format('d/m/y H:i'), 'reference' => $was->invoice_no] : null,
            'lines' => array_map(fn ($l) => [
                'code' => $l['receiptLineHSCode'] ?? null, 'name' => ($l['receiptLineType'] === 'Discount' ? 'Discount: ' : '').$l['receiptLineName'],
                'qty' => (float) $l['receiptLineQuantity'], 'price' => abs($l['receiptLinePrice'] ?? $l['receiptLineTotal'] / $l['receiptLineQuantity']),
                'vat' => isset($l['taxPercent']) ? round($l['receiptLineTotal'] * $l['taxPercent'] / (100 + $l['taxPercent']), 2) : null,
                'rate' => isset($l['taxPercent']) ? $this->percent($l['taxPercent']) : 'Exempt', 'total' => (float) $l['receiptLineTotal'],
            ], $m['receiptLines']),
            'items' => array_sum(array_map(fn ($l) => $l['receiptLineType'] === 'Sale' ? $l['receiptLineQuantity'] : 0, $m['receiptLines'])),
            'currency' => $receipt->currency,
            'total' => (float) $receipt->total,
            'payments' => array_map(fn ($p) => ['name' => self::MONEY[$p['moneyTypeCode']] ?? $p['moneyTypeCode'], 'amount' => (float) $p['paymentAmount']], $m['receiptPayments']),
            // Not printed for a shop that is not registered for VAT.
            'taxes' => empty($receipt->device->config['vatNumber']) ? [] : array_map(fn ($t) => ['rate' => isset($t['taxPercent']) ? $this->percent($t['taxPercent']) : 'Exempt',
                'net' => $t['salesAmountWithTax'] - $t['taxAmount'], 'vat' => (float) $t['taxAmount'], 'gross' => (float) $t['salesAmountWithTax']], $m['receiptTaxes']),
            'note' => $m['receiptNotes'] ?? null,
            'qr' => DocumentStampService::qr($receipt->qr_url),
            'code' => $receipt->qr_code,
            'check_at' => $receipt->device->config['qrUrl'],
            'test' => ! $receipt->exists ? 'SAMPLE: NOT A RECEIPT' : ($receipt->device->live ? null : 'TEST ONLY: NOT A REAL RECEIPT'),
        ];
    }

    /** Z report of a closed day, X report of an open one. */
    public function day(FiscalDay $day): array
    {
        $by = [];
        foreach ($day->receipts()->orderBy('counter')->cursor() as $r) {
            $by[$r->currency] ??= ['taxes' => [], 'invoices' => [0, 0.0], 'returns' => [0, 0.0]];
            $kind = $r->type === 'CreditNote' ? 'returns' : 'invoices';
            $by[$r->currency][$kind] = [$by[$r->currency][$kind][0] + 1, $by[$r->currency][$kind][1] + (float) $r->total];
            foreach ($r->message['receiptTaxes'] as $t) {
                $key = isset($t['taxPercent']) ? (string) $t['taxPercent'] : 'exempt';
                $row = &$by[$r->currency]['taxes'][$key];
                $row ??= ['name' => isset($t['taxPercent']) ? 'VAT '.$this->percent($t['taxPercent']) : 'Exempt', 'percent' => $t['taxPercent'] ?? -1, 'net' => 0.0, 'vat' => 0.0, 'gross' => 0.0];
                $row['net'] += $t['salesAmountWithTax'] - $t['taxAmount'];
                $row['vat'] += $t['taxAmount'];
                $row['gross'] += $t['salesAmountWithTax'];
                unset($row);
            }
        }
        ksort($by);
        foreach ($by as &$c) {
            usort($c['taxes'], fn ($a, $b) => $b['percent'] <=> $a['percent']);
        }

        return [
            'seller' => $this->seller($day->device), 'title' => $day->closed_at ? 'Z REPORT' : 'X REPORT', 'day' => $day->day_no,
            'opened' => $day->opened_at->format('d/m/Y H:i'), 'closed' => $day->closed_at?->format('d/m/Y H:i'),
            'serial' => $day->device->serial_no, 'device' => $day->device->device_no, 'currencies' => $by, 'test' => ! $day->device->live,
        ];
    }

    private function seller(FiscalDevice $device): array
    {
        $c = $device->config ?? [];
        $a = $c['deviceBranchAddress'] ?? [];
        $same = mb_strtolower(trim($c['deviceBranchName'] ?? '')) === mb_strtolower(trim($c['taxPayerName'] ?? ''));

        return [
            'name' => $c['taxPayerName'] ?? '', 'tin' => $c['taxPayerTIN'] ?? '', 'vat' => $c['vatNumber'] ?? null, 'tin_label' => $this->country->fact('tax_number_label', 'TIN', $device->country),
            'branch' => $same ? null : ($c['deviceBranchName'] ?? null),
            'address' => implode(', ', array_filter([trim(($a['houseNo'] ?? '').' '.($a['street'] ?? '')), $a['city'] ?? null, $a['province'] ?? null])),
            'email' => $c['deviceBranchContacts']['email'] ?? null, 'phone' => $c['deviceBranchContacts']['phoneNo'] ?? null,
        ];
    }

    private function percent(float|int $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.').'%';
    }
}
