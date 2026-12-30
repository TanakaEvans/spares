<?php

namespace App\Exceptions;

/** The kit cannot be sold like this; the words say why and what to do. */
class KitException extends DomainException
{
    public function __construct(private readonly string $words, private readonly array $about = [])
    {
        parent::__construct($words);
    }

    public function userMessage(): string
    {
        return $this->words;
    }

    public function context(): array
    {
        return $this->about;
    }
}
