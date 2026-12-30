<?php

namespace App\Exceptions;

/** Cash without a shift, or a shift that cannot be started, ended or corrected now. */
class ShiftException extends DomainException
{
    public function __construct(private readonly string $say, public readonly string $field = 'shift')
    {
        parent::__construct($say);
    }

    public function userMessage(): string
    {
        return $this->say;
    }

    public function context(): array
    {
        return [];
    }
}
