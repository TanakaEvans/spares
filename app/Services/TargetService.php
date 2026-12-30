<?php

namespace App\Services;

use App\Models\JobCard;
use App\Models\Technician;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the mechanics earn on top, by the rule of the business (docs/product/06-workshop-pro.md §6.13). A report: nothing is paid or posted. */
class TargetService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Month by month, because the target is for a month. Free work, warranty and outside work earn nothing.
     *
     * @return list<array{id:int,name:string,hours:float,labour:float,comebacks:int,earns:float}>
     */
    public function rows(string $from, string $to, int|array|null $branchId): array
    {
        $jobs = JobCard::whereIn('status', ['completed', 'invoiced', 'closed'])->fromDay('completed_at', $from)->untilDay('completed_at', $to)->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId));
        $lines = (clone $jobs)->whereNull('no_charge_reason')->with('labours')->get()->flatMap(fn (JobCard $j) => $j->labours->where('is_warranty', false)->whereNull('outside_by')
            ->map(fn ($l) => ['who' => $l->technician_id ?? $j->technician_id, 'month' => Carbon::parse($j->completed_at)->format('Y-m'), 'hours' => (float) $l->hours, 'labour' => (float) $l->line_total]));
        // The mechanic of the first job, not the one who put it right.
        $back = (clone $jobs)->whereNotNull('comeback_of_id')->with('comebackOf:id,technician_id')->get()->countBy(fn (JobCard $j) => $j->comebackOf?->technician_id ?? 0);
        $anHour = (float) $this->settings->get('workshop.incentive_per_sold_hour');
        $share = (float) $this->settings->get('workshop.incentive_pct') / 100;
        $target = (float) $this->settings->get('workshop.incentive_target');

        return Technician::orderBy('name')->get(['id', 'name'])->map(function (Technician $t) use ($lines, $back, $anHour, $share, $target) {
            $mine = $lines->where('who', $t->id);
            $earns = $mine->groupBy('month')->sum(fn (Collection $m) => round($m->sum('hours') * $anHour + max(0, $m->sum('labour') - $target) * $share, 2));

            return ['id' => $t->id, 'name' => $t->name, 'hours' => round($mine->sum('hours'), 1), 'labour' => round($mine->sum('labour'), 2), 'comebacks' => (int) ($back[$t->id] ?? 0), 'earns' => round($earns, 2)];
        })->filter(fn (array $r) => $r['hours'] > 0 || $r['comebacks'] > 0)->values()->all();
    }
}
