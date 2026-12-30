<?php

namespace App\Fiscal\Zimbabwe;

use App\Fiscal\FiscalException;
use App\Fiscal\FiscalSale;
use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Fiscal\Plug;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * ZIMRA, Fiscal Device Gateway API 7.2. The checks before sealing are ZIMRA's
 * own (chapter 8.2.1), because a receipt that it marks red keeps the day open.
 */
class ZimraPlug implements Plug
{
    private const TIME = 'Y-m-d\TH:i:s';

    public function seal(FiscalDevice $device, FiscalSale $sale, int $globalNo, int $counter, CarbonInterface $at, ?string $previousHash): array
    {
        $config = $device->config ?? throw new FiscalException('ZIMRA has not sent the settings of this branch yet. Open Tax and ZIMRA.');
        $sign = $sale->isReturn() ? -1 : 1;
        $type = $sale->isReturn() ? 'CreditNote' : 'FiscalInvoice';
        [$lines, $taxes] = $this->lines($config, $sale, $sign, $at);
        $total = array_sum(array_column($taxes, 'sales'));
        $payments = $this->payments($sale, $sign, $total);
        if ($total * $sign < 0) {
            throw new FiscalException('The total of the sale is below zero.');
        }

        $message = array_filter([
            'receiptType' => $type,
            'receiptCurrency' => $sale->currency,
            'receiptCounter' => $counter,
            'receiptGlobalNo' => $globalNo,
            'invoiceNo' => $sale->invoiceNo,
            'buyerData' => $this->buyer($sale->buyer),
            'receiptNotes' => $sale->isReturn() ? ($sale->note ?: 'Goods returned') : $sale->note,
            'receiptDate' => $at->format(self::TIME),
            'creditDebitNote' => $sale->isReturn() ? $this->original($sale, $total, $at) : null,
            'receiptLinesTaxInclusive' => true,
            'receiptLines' => $lines,
            'receiptTaxes' => array_map(fn ($t) => array_filter(['taxPercent' => $t['percent'], 'taxID' => $t['id'],
                'taxAmount' => $t['tax'] / 100, 'salesAmountWithTax' => $t['sales'] / 100], fn ($v) => $v !== null), $taxes),
            'receiptPayments' => $payments,
            'receiptTotal' => $total / 100,
            'receiptPrintForm' => $sale->a4 ? 'InvoiceA4' : 'Receipt48',
        ], fn ($v) => $v !== null);

        $line = Seal::receiptLine($device->device_no, $type, $sale->currency, $globalNo, $message['receiptDate'], $total / 100,
            array_map(fn ($t) => ['tax' => $t['tax'] / 100, 'sales' => $t['sales'] / 100] + $t, $taxes), $previousHash);
        $signature = $this->sign($device, $line);
        $qr = Seal::qr($config['qrUrl'], $device->device_no, $message['receiptDate'], $globalNo, $signature['signature']);

        return ['type' => $type, 'currency' => $sale->currency, 'total' => bcdiv((string) $total, '100', 2), 'qr_url' => $qr['url'], 'qr_code' => $qr['code'],
            'message' => $message + ['receiptDeviceSignature' => $signature]] + $signature;
    }

    public function close(FiscalDevice $device, FiscalDay $day): array
    {
        $counters = new Counters;
        $day->receipts()->orderBy('counter')->each(fn (FiscalReceipt $r) => $counters->add($r->message));

        return [
            'counters' => $counters->message(),
            'signature' => $this->sign($device, Seal::dayLine($device->device_no, $day->day_no, $day->opened_at->format('Y-m-d'), $counters->rows())),
            'last' => (int) $day->receipts()->max('counter'),
        ];
    }

    public function longestDay(FiscalDevice $device): int
    {
        return (int) ($device->config['taxPayerDayMaxHrs'] ?? 24);
    }

    public function refresh(FiscalDevice $device): array
    {
        $new = [];
        if ($device->certificate_until?->lt(now()->addDays(30))) {
            try {
                $key = DeviceKey::fromPem($device->private_key);
                $certificate = $this->client($device)->renew($key->request($device->serial_no, $device->device_no));
                if ($key->owns($certificate)) {
                    $new['certificate'] = $certificate;
                    $device->certificate = $certificate;
                }
            } catch (FdmsException $e) {
                Log::error('fiscal.renewal_failed', $e->context() + ['device' => $device->device_no]); // the old one still works; tried again in 6 hours
            }
        }
        $config = $this->client($device)->config();
        if (($config['deviceOperatingMode'] ?? 'Online') !== 'Online') {
            throw new FdmsException('config', 200, 'MODE', false, 'The device is set to Offline at ZIMRA.');
        }

        return $new + ['config' => $config, 'config_at' => now(), 'certificate_until' => substr($config['certificateValidTill'], 0, 10)];
    }

    public function lastNumber(FiscalDevice $device): int
    {
        return (int) ($this->client($device)->status()['lastReceiptGlobalNo'] ?? 0);
    }

    public function sendOpening(FiscalDevice $device, FiscalDay $day): array
    {
        try {
            return $this->client($device)->openDay($day->day_no, $day->opened_at->format(self::TIME));
        } catch (FdmsException $e) {
            // Perhaps it took the message and only its answer was lost.
            if (! $e->canRetry) {
                $status = $this->client($device)->status();
                if (($status['lastFiscalDayNo'] ?? null) === $day->day_no && $status['fiscalDayStatus'] !== 'FiscalDayClosed') {
                    return $status;
                }
            }
            throw $e;
        }
    }

    public function sendReceipt(FiscalDevice $device, FiscalReceipt $receipt): array
    {
        $answer = $this->client($device)->submit($receipt->message);
        // NOT CONFIRMED: the specification says that errors are marked with a colour, not where the answer has them (tasks 23, 23.6).
        $errors = array_filter($answer['validationErrors'] ?? [], fn ($e) => ($e['validationErrorColor'] ?? '') === 'Red');
        $problem = $errors ? 'ZIMRA marked it red: '.implode(', ', array_column($errors, 'validationErrorCode')) : null;

        return ['answer_no' => $answer['receiptID'] ?? null, 'problem' => $problem, 'answer' => array_filter(['problem' => $problem]) + $answer];
    }

    public function sendClosing(FiscalDevice $device, FiscalDay $day): array
    {
        $status = $this->client($device)->status();
        if (($status['lastFiscalDayNo'] ?? null) === $day->day_no && in_array($status['fiscalDayStatus'], ['FiscalDayClosed', 'FiscalDayCloseInitiated'], true)) {
            return $status; // it has the report already
        }

        return $this->client($device)->closeDay($day->day_no, $day->closing['counters'], $day->closing['signature'], $day->closing['last']);
    }

    public function dayStatus(FiscalDevice $device, FiscalDay $day): array
    {
        $status = $this->client($device)->status();
        $why = [
            'BadCertificateSignature' => 'the signature is not right', 'MissingReceipts' => 'receipts are missing',
            'ReceiptsWithValidationErrors' => 'a receipt has an error', 'CountersMismatch' => 'its totals are not the same as ours',
        ][$status['fiscalDayClosingErrorCode'] ?? ''] ?? 'no reason was given';

        return [
            'done' => $status['fiscalDayStatus'] === 'FiscalDayClosed' && ($status['lastFiscalDayNo'] ?? null) === $day->day_no,
            'problem' => $status['fiscalDayStatus'] === 'FiscalDayCloseFailed' ? "ZIMRA did not close day {$day->day_no}: {$why}." : null,
            'answer' => $status,
        ];
    }

    private function client(FiscalDevice $device): FdmsClient
    {
        return new FdmsClient($device->device_no, $device->live, $device->certificate, DeviceKey::fromPem($device->private_key));
    }

    private function sign(FiscalDevice $device, string $line): array
    {
        return ['hash' => Seal::hash($line), 'signature' => DeviceKey::fromPem($device->private_key)->sign($line)];
    }

    /** @return array{0: list<array>, 1: list<array{id:int, percent:?float, tax:int, sales:int}>} amounts of the taxes in cents */
    private function lines(array $config, FiscalSale $sale, int $sign, CarbonInterface $at): array
    {
        [$lines, $taxes] = [[], []];
        foreach ($sale->lines as $l) {
            $cents = (int) Seal::cents($l['total']) * $sign;
            if ($cents === 0) {
                continue; // a gift: ZIMRA has no line without a price
            }
            if ($l['qty'] <= 0) {
                throw new FiscalException("{$l['name']}: the quantity must be more than zero.");
            }
            $tax = $this->tax($config, $sale, $l['vat'], $at);
            $key = $tax['taxID'].'/'.($tax['taxPercent'] ?? '');
            $taxes[$key] ??= ['id' => (int) $tax['taxID'], 'percent' => isset($tax['taxPercent']) ? (float) $tax['taxPercent'] : null, 'tax' => 0, 'sales' => 0];
            $taxes[$key]['sales'] += $cents;

            $price = round($cents / 100 / $l['qty'], 2);
            $lines[] = array_filter([
                'receiptLineType' => $cents * $sign > 0 ? 'Sale' : 'Discount',
                'receiptLineNo' => count($lines) + 1,
                'receiptLineHSCode' => $this->hs($config, $l),
                'receiptLineName' => mb_substr($l['name'], 0, 200),
                'receiptLinePrice' => Seal::cents(round($price * $l['qty'], 2)) === (string) $cents ? $price : null, // left out when it does not come out even
                'receiptLineQuantity' => (float) $l['qty'],
                'receiptLineTotal' => $cents / 100,
                'taxPercent' => $taxes[$key]['percent'],
                'taxID' => $taxes[$key]['id'],
            ], fn ($v) => $v !== null);
        }
        if (! $lines) {
            throw new FiscalException('There is nothing to pay on this sale, so ZIMRA has no receipt for it.');
        }
        foreach ($taxes as &$t) {
            $t['tax'] = (int) round($t['sales'] * ($t['percent'] ?? 0) / (100 + ($t['percent'] ?? 0)));
        }

        return [$lines, array_values($taxes)];
    }

    /** The tax as ZIMRA numbers it. A return uses the tax of its sale, also when the rate has changed since. */
    private function tax(array $config, FiscalSale $sale, float|int|null $percent, CarbonInterface $at): array
    {
        $day = $at->toDateString();
        $known = $sale->original ? $sale->original->message['receiptTaxes']
            : array_filter($config['applicableTaxes'], fn ($t) => substr($t['taxValidFrom'], 0, 10) <= $day && (empty($t['taxValidTill']) || substr($t['taxValidTill'], 0, 10) >= $day));
        foreach ($known as $t) {
            if (isset($t['taxPercent']) === ($percent !== null) && abs(($t['taxPercent'] ?? 0) - ($percent ?? 0)) < 0.001) {
                if ($percent > 0 && empty($config['vatNumber']) && ! $sale->original) {
                    throw new FiscalException('ZIMRA has no VAT number for this shop, so a sale cannot have VAT.');
                }

                return $t;
            }
        }
        $words = $percent === null ? 'Exempt from VAT' : "VAT {$percent}%";
        throw new FiscalException($sale->original ? "{$words} was not on the sale that is returned." : "{$words} is not a rate that ZIMRA allows for this shop today.");
    }

    private function hs(array $config, array $line): ?string
    {
        $code = trim((string) ($line['hs'] ?? ''));
        $allowed = empty($config['vatNumber']) || $line['vat'] > 0 ? [4, 8] : [8];
        if ($code === '' && empty($config['vatNumber'])) {
            return null;
        }
        if (! ctype_digit($code) || ! in_array(strlen($code), $allowed, true)) {
            throw new FiscalException("{$line['name']} needs an HS code of ".implode(' or ', $allowed).' digits.', ['hs' => $code]);
        }

        return $code;
    }

    private function payments(FiscalSale $sale, int $sign, int $total): array
    {
        $by = [];
        foreach ($sale->payments as $p) {
            $by[$p['type']] = ($by[$p['type']] ?? 0) + (int) Seal::cents($p['amount']) * $sign;
        }
        if (array_sum($by) !== $total || min($by ?: [0]) * $sign < 0) {
            throw new FiscalException('What was paid is not the same as the total of the sale.', ['paid' => $by, 'total' => $total]);
        }
        $by = array_filter($by);

        return array_map(fn ($type, $cents) => ['moneyTypeCode' => $type, 'paymentAmount' => $cents / 100], array_keys($by), $by);
    }

    /** ZIMRA wants name and TIN, or nothing about the buyer. */
    private function buyer(?array $buyer): ?array
    {
        if (empty($buyer['tin'])) {
            return null;
        }
        if (empty($buyer['name']) || ! preg_match('/^\d{10}$/', $buyer['tin'])) {
            throw new FiscalException('The customer needs a name and a TIN of 10 digits, or no TIN.');
        }

        return array_filter(['buyerRegisterName' => $buyer['name'], 'buyerTIN' => $buyer['tin'], 'VATNumber' => $buyer['vat'] ?? null]);
    }

    private function original(FiscalSale $sale, int $total, CarbonInterface $at): array
    {
        $was = $sale->original;
        if ($was->currency !== $sale->currency) {
            throw new FiscalException("The sale was in {$was->currency}, so the return must be in {$was->currency}.");
        }
        if ($was->sealed_at->lt($at->copy()->subMonthsNoOverflow(12))) {
            throw new FiscalException('ZIMRA takes no return of a sale that is more than 12 months old.');
        }
        $back = FiscalReceipt::where('original_id', $was->id)->pluck('total')->sum(fn ($t) => (int) Seal::cents($t));
        if ((int) Seal::cents($was->total) + $back + $total < 0) {
            throw new FiscalException('More would be given back than was paid on this sale.');
        }

        return ['deviceID' => $was->device->device_no, 'receiptGlobalNo' => $was->global_no, 'fiscalDayNo' => $was->day->day_no];
    }
}
