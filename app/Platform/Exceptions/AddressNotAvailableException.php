<?php

namespace App\Platform\Exceptions;

use App\Exceptions\DomainException;

class AddressNotAvailableException extends DomainException
{
    public function __construct(private readonly string $wanted, private readonly string $why)
    {
        parent::__construct("Address [{$wanted}] not available: {$why}");
    }

    public function userMessage(): string
    {
        return $this->why;
    }

    public function context(): array
    {
        return ['address' => $this->wanted];
    }
}
