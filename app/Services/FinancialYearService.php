<?php

namespace App\Services;

use App\Models\GlPeriod;
use App\Models\GlYear;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Opens the next financial year by itself, so a new year never stops the till. Each company has its own years. */
class FinancialYearService
{
    /** A date further ahead than this is more likely a typing mistake than work. */
    private const DAYS_AHEAD = 31;

    /** The month this day belongs to; makes the years up to it when they are simply not there yet. */
    public function periodFor(CarbonInterface $date, ?int $company = null): ?GlPeriod
    {
        $find = fn () => GlPeriod::untilDay('start_date', $date)->fromDay('end_date', $date)->whereHas('year', fn ($q) => $q->ofCompany($company))->first();
        if (($period = $find()) || $date->gt(now()->addDays(self::DAYS_AHEAD)->endOfDay())) {
            return $period;
        }

        return DB::transaction(function () use ($find, $date, $company) {
            // Two tills at midnight: the second waits here and then finds the year made.
            GlYear::ofCompany($company)->orderBy('id')->lockForUpdate()->first();
            while (! ($period = $find()) && ($last = GlYear::ofCompany($company)->orderByDesc('end_date')->first()) && $last->end_date->lt($date)) {
                $this->openAfter($last);
            }

            return $period;
        });
    }

    private function openAfter(GlYear $last): void
    {
        $this->open(Carbon::parse($last->end_date)->addDay()->startOfDay(), $last->company_id);
    }

    /** Twelve open months from this day. */
    public function open(Carbon $start, ?int $company): void
    {
        $end = $start->copy()->addYearNoOverflow()->subDay();
        $year = GlYear::create(['company_id' => $company, 'name' => 'FY'.$end->format('Y'), 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'status' => 'open']);
        foreach (range(1, 12) as $number) {
            $month = $start->copy()->addMonthsNoOverflow($number - 1);
            $year->periods()->create(['period_number' => $number, 'name' => $month->format('M Y'), 'start_date' => $month->toDateString(),
                'end_date' => $month->copy()->addMonthNoOverflow()->subDay()->toDateString(), 'status' => 'open']);
        }
        Log::info('finance.year_opened', ['year' => $year->name]);
    }
}
