<?php

namespace App\Exceptions;

/** Something about assets, budgets, repeating entries or the year that cannot be done; says why, and at which field. */
class BooksRefusedException extends DomainException
{
    public function __construct(private readonly string $says, public readonly string $field = 'form')
    {
        parent::__construct($says);
    }

    public function userMessage(): string
    {
        return $this->says;
    }

    public function context(): array
    {
        return ['field' => $this->field];
    }
}
