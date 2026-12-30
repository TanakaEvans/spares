<?php

namespace App\Exceptions;

class LaybyException extends DomainException
{
    public function __construct(private readonly string $words, private readonly array $details = [])
    {
        parent::__construct($words);
    }

    public function userMessage(): string
    {
        return $this->words;
    }

    public function context(): array
    {
        return $this->details;
    }
}
