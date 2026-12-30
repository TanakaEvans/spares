<?php

namespace App\Exceptions;

/** Something on the trade portal that cannot be done, in words for the customer or the counter. */
class PortalException extends DomainException
{
    public function __construct(private readonly string $say)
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
