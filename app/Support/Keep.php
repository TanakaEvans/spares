<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * An answer that took the database long is kept for a while; one that came quickly is always asked again. So a
 * small shop always sees the newest, and a very big one does not wait at every click. Only for hints on a screen
 * (best sellers, how many parts have no price), never for money or stock.
 */
class Keep
{
    private const LONG_MS = 150;

    public static function ifSlow(string $key, int $seconds, Closure $ask): mixed
    {
        $kept = Cache::get("keep.{$key}");
        if ($kept !== null) {
            return $kept;
        }
        $from = hrtime(true);
        $answer = $ask();
        if ((hrtime(true) - $from) / 1e6 > self::LONG_MS) {
            Cache::put("keep.{$key}", $answer, $seconds);
        }

        return $answer;
    }
}
