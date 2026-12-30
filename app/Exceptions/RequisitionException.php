<?php

namespace App\Exceptions;

/** Something that cannot be done with a purchase requisition (any more). */
class RequisitionException extends DomainException
{
    public function __construct(private readonly string $says, private readonly array $about = [])
    {
        parent::__construct($says);
    }

    public function userMessage(): string
    {
        return $this->says;
    }

    public function context(): array
    {
        return $this->about;
    }
}
