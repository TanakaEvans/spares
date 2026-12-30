<?php

namespace App\Exceptions;

class LimitReachedException extends DomainException
{
    public function __construct(private readonly string $what, private readonly int $limit)
    {
        parent::__construct("Plan limit reached: {$what} ({$limit})");
    }

    public function userMessage(): string
    {
        return $this->what === 'branches'
            ? "Your plan allows {$this->limit} ".($this->limit === 1 ? 'branch' : 'branches').'. The owner can choose a bigger plan under My plan.'
            : "Your plan allows {$this->limit} people to sign in. The owner can choose a bigger plan or add people under My plan.";
    }

    public function context(): array
    {
        return ['what' => $this->what, 'limit' => $this->limit];
    }
}
