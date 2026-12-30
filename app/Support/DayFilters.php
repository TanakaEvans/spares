<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * onDay, fromDay, untilDay, beforeDay and afterDay on every query. They ask the same as whereDate(), but in a
 * way that lets the database use its index: whereDate() works out a date for every row of the table, which
 * takes seconds in a big shop. Right for columns with and without a time.
 */
class DayFilters
{
    public static function register(): void
    {
        $day = fn (DateTimeInterface|string $on) => Carbon::parse($on)->toDateString();
        $next = fn (DateTimeInterface|string $on) => Carbon::parse($on)->startOfDay()->addDay()->toDateString();

        Builder::macro('fromDay', fn (string $column, DateTimeInterface|string $on) => $this->where($column, '>=', $day($on)));
        Builder::macro('beforeDay', fn (string $column, DateTimeInterface|string $on) => $this->where($column, '<', $day($on)));
        Builder::macro('untilDay', fn (string $column, DateTimeInterface|string $on) => $this->where($column, '<', $next($on)));
        Builder::macro('afterDay', fn (string $column, DateTimeInterface|string $on) => $this->where($column, '>=', $next($on)));
        Builder::macro('onDay', fn (string $column, DateTimeInterface|string $on) => $this->where($column, '>=', $day($on))->where($column, '<', $next($on)));
    }
}
