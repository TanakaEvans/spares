<?php

namespace App\Exceptions;

/** A price file that cannot be read or used as it is. */
class PriceFileException extends DomainException
{
    public function __construct(private readonly string $say, public readonly string $field = 'file')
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
