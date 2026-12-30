<?php

namespace App\Exceptions;

/** Something about a bank statement that the person at the screen can put right. */
class BankFileException extends DomainException
{
    public function __construct(private readonly string $words, public readonly string $field = 'file')
    {
        parent::__construct($words);
    }

    public function userMessage(): string
    {
        return $this->words;
    }

    public function context(): array
    {
        return ['field' => $this->field];
    }
}
