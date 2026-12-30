<?php

namespace App\Exceptions;

class LicenceRefusedException extends DomainException
{
    public function __construct(private readonly string $why)
    {
        parent::__construct($why);
    }

    public function userMessage(): string
    {
        return $this->why;
    }

    public function context(): array
    {
        return [];
    }
}
