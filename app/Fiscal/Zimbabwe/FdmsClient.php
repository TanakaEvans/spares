<?php

namespace App\Fiscal\Zimbabwe;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talks to ZIMRA's Fiscal Device Gateway for one device (specification 7.2,
 * chapter 4). It sends and answers, nothing more: what to send, and when to try
 * again, is decided elsewhere. The key is on disk only while a message is sent.
 */
class FdmsClient
{
    public function __construct(
        private readonly int $deviceId,
        private readonly bool $live = false,
        private readonly ?string $certificate = null,
        private readonly ?DeviceKey $key = null,
    ) {}

    /** Whose device is this? Asked before connecting, so nobody connects to the wrong taxpayer. */
    public function verify(string $activationKey, string $serialNo): array
    {
        return $this->send('verify', ['deviceID' => $this->deviceId, 'activationKey' => $activationKey, 'deviceSerialNo' => $serialNo]);
    }

    /** @return string the certificate of the device */
    public function register(string $activationKey, string $request): string
    {
        return $this->send('register', ['deviceID' => $this->deviceId, 'activationKey' => $activationKey, 'certificateRequest' => $request])['certificate'];
    }

    public function renew(string $request): string
    {
        return $this->send('renew', ['deviceID' => $this->deviceId, 'certificateRequest' => $request])['certificate'];
    }

    public function config(): array
    {
        return $this->send('config');
    }

    public function status(): array
    {
        return $this->send('status');
    }

    public function openDay(int $dayNo, string $openedAt): array
    {
        return $this->send('open', ['deviceID' => $this->deviceId, 'fiscalDayNo' => $dayNo, 'fiscalDayOpened' => $openedAt]);
    }

    public function submit(array $receipt): array
    {
        return $this->send('receipt', ['deviceID' => $this->deviceId, 'receipt' => $receipt]);
    }

    /** ZIMRA answers at once that it has it, and works it out later: ask status(). */
    public function closeDay(int $dayNo, array $counters, array $signature, int $lastReceiptCounter): array
    {
        return $this->send('close', ['deviceID' => $this->deviceId, 'fiscalDayNo' => $dayNo, 'fiscalDayCounters' => $counters,
            'fiscalDayDeviceSignature' => $signature, 'receiptCounter' => $lastReceiptCounter]);
    }

    private function send(string $step, ?array $message = null): array
    {
        $set = config('fiscal.ZW');
        $url = $set[$this->live ? 'live' : 'test'].str_replace('{device}', (string) $this->deviceId, $set['paths'][$step]);
        $files = [];
        try {
            $http = Http::acceptJson()->timeout($set['timeout'])->withoutRedirecting()
                ->withHeaders(['DeviceModelName' => $set['product'], 'DeviceModelVersionNo' => $set['version']]);
            if (! in_array($step, ['verify', 'register'], true)) {
                $http = $this->withCertificate($http, $files);
            }
            $answer = $message === null ? $http->get($url) : $http->post($url, $message);
        } catch (ConnectionException $e) {
            throw new FdmsException($step, 0, null, true, $e->getMessage());
        } finally {
            array_map(unlink(...), $files);
        }

        if (! $answer->successful()) {
            $code = $answer->json('errorCode');
            Log::warning('fiscal.refused', ['step' => $step, 'device' => $this->deviceId, 'status' => $answer->status(), 'code' => $code]);
            throw new FdmsException($step, $answer->status(), is_string($code) ? $code : null, $answer->serverError() || in_array($answer->status(), [408, 429], true), (string) $answer->json('title'));
        }

        return $answer->json() ?? throw new FdmsException($step, $answer->status(), null, true, 'The answer was not readable.');
    }

    /** @param list<string> $files the caller deletes them */
    private function withCertificate(PendingRequest $http, array &$files): PendingRequest
    {
        if (! $this->certificate || ! $this->key) {
            throw new \LogicException('This device is not connected: it has no certificate.');
        }
        foreach (['cert' => $this->certificate, 'ssl_key' => $this->key->pem()] as $option => $text) {
            $files[] = $file = tempnam(sys_get_temp_dir(), 'fd');
            chmod($file, 0600);
            file_put_contents($file, $text);
            $http = $http->withOptions([$option => $file]);
        }

        return $http;
    }
}
