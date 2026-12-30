<?php

namespace App\Exceptions;

use App\Models\StockTakeCount;
use Illuminate\Support\Collection;

/** Somebody counted this part here already; the person decides what is right. */
class AlreadyCountedException extends DomainException
{
    /** @param Collection<int, StockTakeCount> $counts */
    public function __construct(public readonly Collection $counts)
    {
        parent::__construct('Already counted');
    }

    public function userMessage(): string
    {
        return 'This part was counted here already.';
    }

    public function context(): array
    {
        return ['counts' => $this->counts->pluck('id')->all()];
    }
}
