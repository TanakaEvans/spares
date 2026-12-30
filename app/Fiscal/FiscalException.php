<?php

namespace App\Fiscal;

use App\Exceptions\DomainException;

/** The sale cannot be a fiscal sale as it stands. Said before anything is posted. */
class FiscalException extends DomainException
{
    public function __construct(private readonly string $words, private readonly array $more = [])
    {
        parent::__construct($words);
    }

    public function userMessage(): string
    {
        return $this->words;
    }

    public function context(): array
    {
        return $this->more;
    }
}
