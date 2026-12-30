<?php

namespace App\Exceptions;

class CustomerTooLateException extends DomainException
{
    public function __construct(private readonly string $customer, private readonly int $daysLate)
    {
        parent::__construct("Customer {$customer} is {$daysLate} days late.");
    }

    public function userMessage(): string
    {
        return "{$this->customer} is {$this->daysLate} days late with a payment, so nothing more may go on account. Take the late payment first, or sell for cash or card.";
    }

    public function context(): array
    {
        return ['customer' => $this->customer, 'days_late' => $this->daysLate];
    }
}
