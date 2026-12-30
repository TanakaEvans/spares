<?php

namespace App\Exceptions;

/** This branch cannot have a till that sells without internet. */
class OfflineTillException extends DomainException
{
    public function __construct(private readonly string $words)
    {
        parent::__construct($words);
    }

    public function userMessage(): string
    {
        return $this->words;
    }

    public function context(): array
    {
        return [];
    }
}
