<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Days between two dates without making date objects: for work over thousands of rows. */
class Days
{
    /** "2026-12-23 00:00:00" or "2026-12-23" => days since 1970. */
    public static function number(string $date): int
    {
        return intdiv(gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)), 86400);
    }

    public static function date(int $number): string
    {
        return gmdate('Y-m-d', $number * 86400);
    }

    /** The same in a question to the database: days from the first column to the second. */
    public static function sql(string $from, string $to): string
    {
        return DB::getDriverName() === 'sqlite' ? "(julianday(date({$to})) - julianday(date({$from})))" : "DATEDIFF({$to}, {$from})";
    }
}
