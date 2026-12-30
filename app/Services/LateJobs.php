<?php

namespace App\Services;

use App\Models\JobCard;
use App\Models\NotificationRoute;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Support\Collection;

/** Cars that will not be ready in time: warn while something can still be done (§6.8). */
class LateJobs
{
    /** The car is with us and not ready. */
    public const BUSY = ['open', 'allocated', 'estimate_sent', 'approved', 'in_progress', 'awaiting_parts', 'awaiting_customer', 'on_hold', 'quality_check'];

    private const EVENT = 'workshop.job_running_late';

    public function __construct(private readonly SettingsService $settings, private readonly NotificationRouterService $tell, private readonly FeatureService $features) {}

    /** late | soon | ok; null when nothing was promised or the car is ready. */
    public function light(JobCard $job): ?string
    {
        if ($job->promised_at === null || ! in_array($job->status, self::BUSY, true)) {
            return null;
        }
        if ($job->promised_at->isPast()) {
            return 'late';
        }

        return $job->promised_at->lte(now()->addMinutes((int) $this->settings->get('workshop.promised_time_reminder_mins', $job->branch_id))) ? 'soon' : 'ok';
    }

    /** Each job is told once for each promise. @return Collection<int, JobCard> */
    public function warn(): Collection
    {
        return JobCard::whereIn('status', self::BUSY)->whereNotNull('promised_at')->whereNull('late_told_at')
            ->whereBetween('promised_at', [now()->subDay(), now()->addDay()])->with('vehicle.make', 'vehicle.model', 'technician:id,name')->get()
            ->filter(fn (JobCard $j) => in_array($this->light($j), ['late', 'soon'], true) && $this->features->enabled('workshop', $j->branch_id))
            ->each(function (JobCard $j) {
                $say = [
                    'title' => ($j->vehicle?->label() ?? $j->job_number).' was promised for '.$j->promised_at->format('H:i'),
                    'message' => "Job {$j->job_number} is not finished".($j->technician ? " ({$j->technician->name})" : '').'. Call the customer if it will be later.',
                    'url' => route('workshop.jobs.show', $j, false),
                ];
                $this->tell->fire(self::EVENT, $say, $j->branch_id);
                // Nobody was chosen for this message: then whoever opened the job hears it.
                if (! NotificationRoute::where('event_key', self::EVENT)->exists()) {
                    User::active()->find($j->opened_by)?->notify(new SystemAlert(self::EVENT, config('notification_events')[self::EVENT], $say));
                }
                $j->update(['late_told_at' => now()]);
            })->values();
    }
}
