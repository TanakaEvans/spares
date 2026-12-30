<?php

namespace App\Exceptions;

/** The workshop cannot do this now. `field` is where the form shows it. */
class WorkshopException extends DomainException
{
    public function __construct(private readonly string $say, public readonly string $field = 'job')
    {
        parent::__construct($say);
    }

    public function userMessage(): string
    {
        return $this->say;
    }

    public function context(): array
    {
        return ['field' => $this->field];
    }
}
