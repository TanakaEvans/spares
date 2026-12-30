<?php

namespace App\Platform\Exceptions;

use App\Exceptions\DomainException;

/** Something the rules do not allow; the message is for the person. */
class RefusedException extends DomainException
{
    public function userMessage(): string
    {
        return $this->getMessage();
    }

    public function context(): array
    {
        return [];
    }
}
