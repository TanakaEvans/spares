<?php

namespace App\Exceptions;

/** A yes that cannot be carried out any more. */
class ApprovalRefusedException extends DomainException
{
    public function __construct(private readonly string $says)
    {
        parent::__construct($says);
    }

    public function userMessage(): string
    {
        return $this->says;
    }

    public function context(): array
    {
        return [];
    }
}
