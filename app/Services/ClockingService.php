<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\Technician;
use App\Models\TechnicianDay;
use App\Models\TechnicianTimeLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Who works on what, and for how long (docs/product/06-workshop-pro.md §6.6). A mechanic is on one job at a time. */
class ClockingService
{
    /** Why the work stops => what the job waits for; null: the job itself goes on. */
    public const STOPS = ['parts' => 'awaiting_parts', 'customer' => 'awaiting_customer', 'break' => null, 'other_job' => null];

    private const TRIES = 3;

    public function __construct(private readonly SettingsService $settings, private readonly FeatureService $features) {}

    // ── Who is it? ───────────────────────────────────────────────────────

    /** Three wrong PINs close the name for one minute. */
    public function checkPin(Technician $who, string $pin): void
    {
        $right = DB::transaction(function () use ($who, $pin) {
            $t = Technician::whereKey($who->id)->lockForUpdate()->firstOrFail();
            if ($t->pin_locked_until?->isFuture()) {
                return null;
            }
            if ($t->pin !== null && $t->is_active && Hash::check($pin, $t->pin)) {
                $t->forceFill(['pin_tries' => 0, 'pin_locked_until' => null])->save();

                return true;
            }
            $tries = $t->pin_tries + 1;
            $t->forceFill($tries >= self::TRIES ? ['pin_tries' => 0, 'pin_locked_until' => now()->addMinute()] : ['pin_tries' => $tries])->save();

            return $tries >= self::TRIES ? null : false;
        });
        if ($right !== true) {
            throw new WorkshopException($right === null ? 'Wrong PIN three times. Wait one minute, then try again.' : 'This PIN is not right.', 'pin');
        }
    }

    public function setPin(Technician $who, ?string $pin): void
    {
        $who->forceFill(['pin' => $pin === null ? null : Hash::make($pin), 'pin_tries' => 0, 'pin_locked_until' => null])->save();
    }

    // ── The day ──────────────────────────────────────────────────────────

    public function today(Technician $who): ?TechnicianDay
    {
        return TechnicianDay::where('technician_id', $who->id)->whereNull('ended_at')->latest('id')->first();
    }

    public function startDay(Technician $who): TechnicianDay
    {
        return DB::transaction(function () use ($who) {
            $this->lock($who);

            return $this->today($who) ?? TechnicianDay::create(['technician_id' => $who->id, 'started_at' => now()]);
        });
    }

    public function endDay(Technician $who): void
    {
        DB::transaction(function () use ($who) {
            $this->lock($who);
            $this->stopLogs(TechnicianTimeLog::where('technician_id', $who->id), 'day_over');
            $this->today($who)?->update(['ended_at' => now()]);
        });
    }

    // ── The work ─────────────────────────────────────────────────────────

    public function running(Technician $who): ?TechnicianTimeLog
    {
        return TechnicianTimeLog::where('technician_id', $who->id)->whereNull('clock_off')->latest('id')->first();
    }

    /** Start or go on. What the mechanic was busy with stops by itself. */
    public function start(JobCard $job, Technician $who, ?int $userId): void
    {
        DB::transaction(function () use ($job, $who, $userId) {
            $this->lock($who);
            $job = JobCard::whereKey($job->id)->lockForUpdate()->firstOrFail();
            $already = $this->running($who)?->job_card_id === $job->id;
            if ($already && $job->status === 'in_progress') {
                return; // pressed twice
            }
            if ($job->status !== 'in_progress') {
                if (! $job->canTransitionTo('in_progress')) {
                    throw new WorkshopException($job->status === 'estimate_sent' ? 'The customer has not said yes yet.' : 'This job cannot be started now.', 'clock');
                }
                app(JobCardService::class)->transition($job, 'in_progress', $userId);
            }
            if ($job->technician_id === null) {
                $job->update(['technician_id' => $who->id]);
            }
            if ($already) {
                return; // the office made the job wait while the clock was running: it goes on
            }
            $this->stopLogs(TechnicianTimeLog::where('technician_id', $who->id), 'other_job');
            $this->startDay($who);
            TechnicianTimeLog::create(['job_card_id' => $job->id, 'technician_id' => $who->id, 'clock_on' => now()]);
        });
    }

    public function pause(JobCard $job, Technician $who, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($job, $who, $reason, $userId) {
            $this->lock($who);
            $this->stopLogs(TechnicianTimeLog::where('technician_id', $who->id)->where('job_card_id', $job->id), $reason);
            $to = self::STOPS[$reason];
            // The job waits only when nobody else is still working on it.
            if ($to && ! $this->others($job, $who)->exists() && $job->fresh()->canTransitionTo($to)) {
                app(JobCardService::class)->transition($job->fresh(), $to, $userId);
            }
        });
    }

    public function finish(JobCard $job, Technician $who, ?int $userId): void
    {
        DB::transaction(function () use ($job, $who, $userId) {
            $this->lock($who);
            if ($other = $this->others($job, $who)->with('technician:id,name')->first()) {
                throw new WorkshopException("{$other->technician->name} is still working on this job.", 'clock');
            }
            $job = $job->fresh();
            if (! $job->canTransitionTo('completed')) {
                throw new WorkshopException('Start the job first.', 'clock');
            }
            // With a final check on, somebody looks at the car first. Both stop the clock.
            $check = $job->status !== 'quality_check' && app(JobCheckService::class)->needed($job->branch_id);
            app(JobCardService::class)->transition($job, $check ? 'quality_check' : 'completed', $userId);
        });
    }

    /** The job is over or waits: nobody works on it any more. Called for every change of status. */
    public function jobStopped(JobCard $job, string $why): void
    {
        $this->stopLogs(TechnicianTimeLog::where('job_card_id', $job->id), $why);
    }

    private function others(JobCard $job, Technician $who)
    {
        return TechnicianTimeLog::where('job_card_id', $job->id)->where('technician_id', '!=', $who->id)->whereNull('clock_off');
    }

    private function stopLogs($logs, string $why): void
    {
        foreach ($logs->whereNull('clock_off')->lockForUpdate()->get() as $log) {
            $this->close($log, now(), $why);
        }
    }

    private function close(TechnicianTimeLog $log, Carbon $at, string $why, bool $guessed = false): void
    {
        $log->update(['clock_off' => $at, 'minutes' => max(0, (int) round($log->clock_on->diffInSeconds($at) / 60)), 'stopped_for' => $why, 'guessed' => $guessed]);
    }

    private function lock(Technician $who): void
    {
        Technician::whereKey($who->id)->lockForUpdate()->first();
    }

    /**
     * Somebody went home and pressed nothing: yesterday's clocks stop after a normal
     * day, and are marked, so one forgotten button does not spoil the figures.
     */
    public function closeForgotten(): int
    {
        $n = 0;
        foreach (TechnicianDay::whereNull('ended_at')->where('started_at', '<', today())->with('technician')->get() as $day) {
            $day->update(['ended_at' => $this->normalEnd($day->started_at, $day->technician), 'guessed' => true]);
            $n++;
        }
        foreach (TechnicianTimeLog::whereNull('clock_off')->where('clock_on', '<', today())->with('technician')->get() as $log) {
            $day = TechnicianDay::where('technician_id', $log->technician_id)->where('started_at', '<=', $log->clock_on)->latest('started_at')->first();
            $end = $day?->ended_at?->gt($log->clock_on) ? $day->ended_at : $this->normalEnd($log->clock_on, $log->technician);
            $this->close($log, $end->copy(), 'forgotten', true);
            $n++;
        }

        return $n;
    }

    private function normalEnd(Carbon $from, ?Technician $who): Carbon
    {
        $end = $from->copy()->addMinutes((int) round(60 * (float) $this->settings->get('workshop.hours_per_day', $who?->branch_id)));

        return $end->min($from->copy()->endOfDay()->startOfSecond());
    }

    // ── Figures ──────────────────────────────────────────────────────────

    /**
     * Per mechanic: hours sold, hours on jobs, hours at work.
     *
     * @return list<array{id:int, name:string, sold:float, on_jobs:float, at_work:float, efficiency:?float, use_of_time:?float, guessed:bool}>
     */
    public function figures(string $from, string $to, int|array|null $branchId = null, ?int $only = null): array
    {
        $between = [$from.' 00:00:00', $to.' 23:59:59'];
        // A job counts on the day it was finished: then its hours are sold, and its clock is complete.
        $done = fn ($q) => $q->whereIn('status', ['completed', 'invoiced', 'closed'])->whereBetween('completed_at', $between)->when($branchId, fn ($x) => $x->whereIn('branch_id', (array) $branchId));
        $sold = JobCardLabour::where('approved', true)->whereNull('outside_by')->where('is_warranty', false)->whereHas('jobCard', $done)->with('jobCard:id,technician_id')->get()
            ->groupBy(fn (JobCardLabour $l) => $l->technician_id ?? $l->jobCard->technician_id)->map(fn (Collection $g) => (float) $g->sum('hours'));
        $onDone = TechnicianTimeLog::whereNotNull('clock_off')->whereHas('jobCard', $done)->selectRaw('technician_id, SUM(minutes) as m')->groupBy('technician_id')->pluck('m', 'technician_id');
        $logs = TechnicianTimeLog::whereNotNull('clock_off')->whereBetween('clock_on', $between)->get()->groupBy('technician_id');
        $days = TechnicianDay::whereNotNull('ended_at')->whereBetween('started_at', $between)->get()->groupBy('technician_id');

        return Technician::when($only, fn ($q) => $q->whereKey($only))->when($branchId, fn ($q) => $q->where(fn ($x) => $x->whereNull('branch_id')->orWhere('branch_id', $branchId)))->orderBy('name')->get()
            ->map(function (Technician $t) use ($sold, $onDone, $logs, $days) {
                $clocked = (float) ($onDone[$t->id] ?? 0) / 60;
                $busy = (float) ($logs->get($t->id)?->sum('minutes') ?? 0) / 60;
                $here = (float) ($days->get($t->id)?->sum(fn (TechnicianDay $d) => $d->started_at->diffInMinutes($d->ended_at)) ?? 0) / 60;
                $hours = $sold[$t->id] ?? 0.0;

                return ['id' => $t->id, 'name' => $t->name, 'sold' => round($hours, 1), 'on_jobs' => round($busy, 1), 'at_work' => round($here, 1),
                    'efficiency' => $clocked > 0 ? round($hours / $clocked * 100) : null, 'use_of_time' => $here > 0 ? min(100.0, round($busy / $here * 100)) : null,
                    'guessed' => (bool) ($logs->get($t->id)?->contains('guessed', true) || $days->get($t->id)?->contains('guessed', true))];
            })->filter(fn (array $r) => $only || $r['sold'] + $r['on_jobs'] + $r['at_work'] > 0)->values()->all();
    }
}
