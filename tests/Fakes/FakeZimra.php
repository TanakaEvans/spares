<?php

namespace Tests\Fakes;

use App\Fiscal\Zimbabwe\Counters;
use App\Fiscal\Zimbabwe\DeviceKey;
use App\Fiscal\Zimbabwe\Seal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** A stand-in for ZIMRA that checks as its specification 7.2 says (chapters 3, 4, 6 and 8.2.1), for one device. */
class FakeZimra
{
    public bool $line = true;

    /** Takes the next message of this step, but its answer is lost on the way. */
    public ?string $loseAnswerOf = null;

    public string $status = 'FiscalDayClosed';

    public ?string $error = null;

    public int $dayNo = 0;

    public ?string $openedAt = null;

    /** @var list<array> of all days */
    public array $receipts = [];

    /** @var list<array> of this day */
    public array $today = [];

    public array $red = [];

    /** @var list<string> */
    public array $heard = [];

    public ?string $vatNumber = '220123456';

    public array $taxes = [
        ['taxID' => 1, 'taxName' => 'Exempt', 'taxValidFrom' => '2023-01-01T00:00:00'],
        ['taxID' => 2, 'taxPercent' => 0, 'taxName' => 'Zero rated', 'taxValidFrom' => '2023-01-01T00:00:00'],
        ['taxID' => 3, 'taxPercent' => 15, 'taxName' => 'Standard', 'taxValidFrom' => '2023-01-01T00:00:00', 'taxValidTill' => '2025-12-31T00:00:00'],
        ['taxID' => 4, 'taxPercent' => 15.5, 'taxName' => 'Standard', 'taxValidFrom' => '2026-01-01T00:00:00'],
    ];

    public function __construct(public ?string $public = null, private readonly int $device = 187)
    {
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => $this->hear($r));
    }

    private function hear(Request $r)
    {
        if (! $this->line) {
            throw new ConnectionException('No line');
        }
        $step = basename(parse_url($r->url(), PHP_URL_PATH));
        $this->heard[] = $step;
        $answer = $this->{lcfirst($step)}($r->data());
        if ($this->loseAnswerOf === $step) {
            $this->loseAnswerOf = null;
            throw new ConnectionException('The answer was lost');
        }

        return is_string($answer) ? Http::response(['title' => $answer, 'errorCode' => $answer], 422) : Http::response(['operationID' => 'op'] + $answer);
    }

    private function getConfig(): array
    {
        return array_filter(['taxPayerName' => 'Harare Spares', 'taxPayerTIN' => '2000123456', 'vatNumber' => $this->vatNumber, 'deviceOperatingMode' => 'Online', 'taxPayerDayMaxHrs' => 24,
            'applicableTaxes' => $this->taxes, 'certificateValidTill' => '2028-01-01', 'qrUrl' => 'https://fdmstest.zimra.co.zw']);
    }

    private function getStatus(): array
    {
        return array_filter(['fiscalDayStatus' => $this->status, 'lastFiscalDayNo' => $this->dayNo ?: null, 'lastReceiptGlobalNo' => end($this->receipts)['receiptGlobalNo'] ?? null, 'fiscalDayClosingErrorCode' => $this->error]);
    }

    private function verifyTaxpayerInformation(array $m): array|string
    {
        return $m['activationKey'] === 'ABCD1234' ? ['taxPayerName' => 'Harare Spares', 'taxPayerTIN' => '2000123456', 'vatNumber' => $this->vatNumber, 'deviceBranchName' => 'Main',
            'deviceBranchAddress' => ['province' => 'Harare', 'street' => 'Kaguvi Street', 'houseNo' => '12']] : 'DEV02';
    }

    private function registerDevice(array $m): array|string
    {
        if ($m['activationKey'] !== 'ABCD1234' || $this->public) {
            return 'DEV02'; // the key works once
        }

        return $this->issueCertificate($m);
    }

    private function issueCertificate(array $m): array
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'config' => app_path('Fiscal/Zimbabwe/openssl.cnf'), 'digest_alg' => 'sha256'];
        openssl_x509_export(openssl_csr_sign($m['certificateRequest'], null, openssl_pkey_new($options), 700, $options), $certificate);
        $this->public = $certificate;

        return ['certificate' => $certificate];
    }

    private function openDay(array $m): array|string
    {
        if ($this->status !== 'FiscalDayClosed' || $m['fiscalDayNo'] !== $this->dayNo + 1) {
            return 'FISC01';
        }
        [$this->status, $this->dayNo, $this->openedAt, $this->today] = ['FiscalDayOpened', $m['fiscalDayNo'], $m['fiscalDayOpened'], []];

        return ['fiscalDayNo' => $this->dayNo];
    }

    private function submitReceipt(array $m): array|string
    {
        $r = $m['receipt'];
        foreach ($this->receipts as $i => $known) {
            if ($known['receiptGlobalNo'] === $r['receiptGlobalNo'] && $known['receiptDeviceSignature']['hash'] === $r['receiptDeviceSignature']['hash']) {
                return ['receiptID' => $i + 1, 'serverDate' => '2026-12-22T00:00:00'];
            }
        }
        if (! in_array($this->status, ['FiscalDayOpened', 'FiscalDayCloseFailed'], true)) {
            return 'RCPT01';
        }
        $errors = $this->check($r);
        $this->receipts[] = $this->today[] = $r;
        $this->red = [...$this->red, ...$errors];

        return ['receiptID' => count($this->receipts), 'serverDate' => '2026-12-22T00:00:00', 'validationErrors' => array_map(fn ($e) => ['validationErrorCode' => $e, 'validationErrorColor' => 'Red'], $errors)];
    }

    private function closeDay(array $m): array|string
    {
        if ($m['fiscalDayNo'] !== $this->dayNo || $this->red || $m['receiptCounter'] !== count($this->today)) {
            return 'FISC04';
        }
        $ours = new Counters;
        array_map($ours->add(...), $this->today);
        $line = Seal::dayLine($this->device, $this->dayNo, substr($this->openedAt, 0, 10), $ours->rows());
        $good = $m['fiscalDayCounters'] == $ours->message() && DeviceKey::verifies($line, $m['fiscalDayDeviceSignature']['signature'], $this->public);
        [$this->status, $this->error] = $good ? ['FiscalDayClosed', null] : ['FiscalDayCloseFailed', 'CountersMismatch'];

        return [];
    }

    /** @return list<string> */
    private function check(array $r): array
    {
        $cents = fn ($n) => (int) round($n * 100);
        $sum = fn (array $rows, string $of) => array_sum(array_map(fn ($x) => $cents($x[$of]), $rows));
        [$last, $before] = [end($this->today) ?: null, end($this->receipts) ?: null];
        $sign = $r['receiptType'] === 'CreditNote' ? -1 : 1;
        $total = $cents($r['receiptTotal']);
        $line = Seal::receiptLine($this->device, $r['receiptType'], $r['receiptCurrency'], $r['receiptGlobalNo'], $r['receiptDate'], $r['receiptTotal'],
            array_map(fn ($t) => ['id' => $t['taxID'], 'percent' => $t['taxPercent'] ?? null, 'tax' => $t['taxAmount'], 'sales' => $t['salesAmountWithTax']], $r['receiptTaxes']), $last['receiptDeviceSignature']['hash'] ?? null);
        $was = $sign < 0 ? collect($this->receipts)->firstWhere('receiptGlobalNo', $r['creditDebitNote']['receiptGlobalNo'] ?? 0) : null;

        return array_keys(array_filter([
            'RCPT011' => $r['receiptCounter'] !== ($last['receiptCounter'] ?? 0) + 1,
            'RCPT012' => $r['receiptGlobalNo'] !== ($before['receiptGlobalNo'] ?? 0) + 1,
            'RCPT013' => collect($this->receipts)->contains('invoiceNo', $r['invoiceNo']),
            'RCPT014' => $r['receiptDate'] <= $this->openedAt,
            'RCPT016' => ! $r['receiptLines'],
            'RCPT018' => ! $r['receiptPayments'],
            'RCPT019' => $sum($r['receiptLines'], 'receiptLineTotal') !== $total,
            'RCPT020' => ! DeviceKey::verifies($line, $r['receiptDeviceSignature']['signature'], $this->public) || $r['receiptDeviceSignature']['hash'] !== Seal::hash($line),
            'RCPT022' => collect($r['receiptLines'])->contains(fn ($l) => isset($l['receiptLinePrice']) && $l['receiptLinePrice'] * $sign * ($l['receiptLineType'] === 'Sale' ? 1 : -1) <= 0),
            'RCPT023' => collect($r['receiptLines'])->contains(fn ($l) => $l['receiptLineQuantity'] <= 0),
            'RCPT024' => collect($r['receiptLines'])->contains(fn ($l) => isset($l['receiptLinePrice']) && $cents($l['receiptLinePrice'] * $l['receiptLineQuantity']) !== $cents($l['receiptLineTotal'])),
            'RCPT026' => collect($r['receiptTaxes'])->contains(fn ($t) => $cents($t['taxAmount']) !== (int) round($sum(array_filter($r['receiptLines'], fn ($l) => $l['taxID'] === $t['taxID']), 'receiptLineTotal') * ($t['taxPercent'] ?? 0) / (100 + ($t['taxPercent'] ?? 0)))),
            'RCPT029' => $sign > 0 && isset($r['creditDebitNote']),
            'RCPT030' => $before && $r['receiptDate'] <= $before['receiptDate'],
            'RCPT032' => $sign < 0 && ! $was,
            'RCPT034' => $sign < 0 && empty($r['receiptNotes']),
            'RCPT036' => $was && array_diff(array_column($r['receiptTaxes'], 'taxID'), array_column($was['receiptTaxes'], 'taxID')),
            'RCPT038' => $sum($r['receiptTaxes'], 'salesAmountWithTax') !== $total,
            'RCPT039' => $sum($r['receiptPayments'], 'paymentAmount') !== $total,
            'RCPT040' => $total * $sign < 0,
            'RCPT042' => $was && $was['receiptCurrency'] !== $r['receiptCurrency'],
            'RCPT047' => $this->vatNumber && collect($r['receiptLines'])->contains(fn ($l) => empty($l['receiptLineHSCode'])),
        ]));
    }
}
