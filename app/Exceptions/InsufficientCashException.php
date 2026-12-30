<?php

namespace App\Exceptions;

use App\Services\CurrencyService;

class InsufficientCashException extends DomainException
{
    public function __construct(private readonly string $place, private readonly float $wanted, private readonly float $there, private readonly ?string $symbol = null)
    {
        parent::__construct("Not enough money in {$place}: wanted {$wanted}, there is {$there}.");
    }

    public function userMessage(): string
    {
        $say = fn (float $n) => app(CurrencyService::class)->say($n, $this->symbol);

        return sprintf('There is only %s in the %s, so %s cannot come out of it.', $say(max(0, $this->there)), $this->symbol ? $this->place : mb_strtolower($this->place), $say($this->wanted));
    }

    public function context(): array
    {
        return ['place' => $this->place, 'wanted' => $this->wanted, 'there' => $this->there];
    }
}
