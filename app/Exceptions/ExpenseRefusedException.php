<?php

namespace App\Exceptions;

/** An expense that breaks one of the shop's own rules. `field` is where the form shows it. */
class ExpenseRefusedException extends DomainException
{
    public function __construct(private readonly string $say, public readonly string $field = 'expense')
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
