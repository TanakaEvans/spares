<?php

namespace App\Exceptions;

/** A paper that cannot be sent this way. */
class SendException extends DomainException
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
