<?php

namespace App\Fiscal\Zimbabwe;

use App\Exceptions\DomainException;

/** ZIMRA said no (or did not answer). `canRetry`: the same message may be sent again later without a change. */
class FdmsException extends DomainException
{
    private const SAY = [
        'DEV01' => 'ZIMRA does not know this device, or it is switched off there.',
        'DEV02' => 'The activation key is not right. Look at the letter from ZIMRA again.',
        'DEV03' => 'ZIMRA did not accept our certificate request.',
        'DEV04' => 'ZIMRA has blocked this kind of device.',
        'DEV05' => 'ZIMRA says this taxpayer is not active.',
        'DEV06' => 'ZIMRA does not know this product and version yet.',
    ];

    public function __construct(public readonly string $step, public readonly int $status, public readonly ?string $errorCode, public readonly bool $canRetry, private readonly string $said = '')
    {
        parent::__construct("ZIMRA {$step}: HTTP {$status} {$errorCode} {$said}");
    }

    public function userMessage(): string
    {
        return self::SAY[$this->errorCode] ?? match (true) {
            $this->canRetry => 'ZIMRA cannot be reached. We try again by ourselves.',
            $this->status === 401 => 'ZIMRA did not accept the certificate of this device. Connect it again.',
            default => 'ZIMRA did not accept the message'.($this->errorCode ? " ({$this->errorCode})" : '').'.',
        };
    }

    public function context(): array
    {
        return ['step' => $this->step, 'status' => $this->status, 'code' => $this->errorCode, 'said' => $this->said];
    }
}
