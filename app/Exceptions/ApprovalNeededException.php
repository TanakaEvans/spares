<?php

namespace App\Exceptions;

/** The owner's rule says somebody else must say yes first. Thrown inside a transaction, so nothing is saved. */
class ApprovalNeededException extends DomainException
{
    public function __construct(public readonly string $rule, public readonly float $amount, private readonly string $says)
    {
        parent::__construct("Approval needed: {$rule}");
    }

    public function userMessage(): string
    {
        return $this->says;
    }

    public function context(): array
    {
        return ['rule' => $this->rule, 'amount' => $this->amount];
    }
}
