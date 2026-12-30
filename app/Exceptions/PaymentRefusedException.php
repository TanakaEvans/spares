<?php

namespace App\Exceptions;

/** What the customer pays does not add up, or this way to pay cannot be used now. */
class PaymentRefusedException extends DomainException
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
