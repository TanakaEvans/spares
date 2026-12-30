<?php

namespace App\Exceptions;

/** Another system cannot be reached, or what it asks is not allowed; says why. */
class ConnectionRefusedException extends DomainException
{
    public function __construct(private readonly string $says, public readonly string $error = 'refused', public readonly int $status = 422)
    {
        parent::__construct($says);
    }

    public function userMessage(): string
    {
        return $this->says;
    }

    public function context(): array
    {
        return ['error' => $this->error];
    }
}
