<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\InspectionTemplate;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use App\Models\JobFinding;
use App\Models\JobInspection;
use Illuminate\Support\Facades\DB;

/**
 * Inspection → findings → work the customer can say yes to. The work itself is an ordinary
 * labour line that waits on the quotation, so EstimateService decides what may start.
 */
class InspectionService
{
    public function __construct(private readonly JobCardService $jobs, private readonly EstimateService $estimates) {}

    public function start(JobCard $job, InspectionTemplate $template, ?int $technician): JobInspection
    {
        $this->assertOpen($job);
        $made = JobInspection::create(['job_card_id' => $job->id, 'inspection_template_id' => $template->id, 'name' => $template->name, 'technician_id' => $technician ?? $job->technician_id,
            'answers' => array_map(fn (string $item) => ['item' => $item, 'answer' => null, 'note' => null], array_values($template->items)), 'user_id' => auth()->id()]);
        JobCardEvent::note($job->id, 'inspection', "Inspection started: {$template->name}");

        return $made;
    }

    /** Saves the answers; at the end, everything that is not good becomes a finding. */
    public function answer(JobInspection $inspection, array $given, ?string $summary, bool $finish): string
    {
        return DB::transaction(function () use ($inspection, $given, $summary, $finish) {
            $inspection = JobInspection::whereKey($inspection->id)->lockForUpdate()->firstOrFail();
            $job = $inspection->jobCard;
            $this->assertOpen($job);
            if ($inspection->finished_at) {
                throw new WorkshopException('This inspection is finished. Start a new one.', 'inspection');
            }
            // The questions stay ours: only the answer and the note come from the screen.
            $answers = array_map(fn (array $a, int $i) => ['item' => $a['item'], 'answer' => $given[$i]['answer'] ?? null, 'note' => $given[$i]['note'] ?? null], $inspection->answers, array_keys($inspection->answers));
            $missing = count(array_filter($answers, fn ($a) => $a['answer'] === null));
            if ($finish && $missing > 0) {
                throw new WorkshopException($missing === 1 ? 'One point has no answer yet.' : "{$missing} points have no answer yet.", 'inspection');
            }
            $inspection->update(['answers' => $answers, 'summary' => $summary, 'finished_at' => $finish ? now() : null]);
            if (! $finish) {
                return 'Saved. You can go on later.';
            }
            $found = array_filter($answers, fn ($a) => in_array($a['answer'], ['soon', 'bad'], true));
            foreach ($found as $a) {
                JobFinding::create(['job_card_id' => $job->id, 'job_inspection_id' => $inspection->id, 'item' => mb_substr($a['item'], 0, 200), 'description' => mb_substr($a['item'].($a['note'] ? ': '.$a['note'] : ''), 0, 255),
                    'urgency' => $a['answer'] === 'bad' ? 'safety' : 'soon', 'user_id' => auth()->id()]);
            }
            JobCardEvent::note($job->id, 'inspection', "Inspection finished: {$inspection->name}, ".count($found).' found');

            return $found === [] ? 'Inspection finished. Everything is good.' : 'Inspection finished. Now decide what to do with each finding.';
        });
    }

    public function find(JobCard $job, array $data): JobFinding
    {
        $this->assertOpen($job);
        JobCardEvent::note($job->id, 'inspection', "Found: {$data['description']}");

        return JobFinding::create($data + ['job_card_id' => $job->id, 'user_id' => auth()->id()]);
    }

    public function propose(JobFinding $finding, array $data): string
    {
        return DB::transaction(function () use ($finding, $data) {
            $job = $finding->jobCard;
            $this->assertOpen($job);
            $this->jobs->addLabour($job, array_filter(['labour_code_id' => $data['labour_code_id'] ?? null, 'rate' => $data['rate'] ?? null], fn ($v) => $v !== null) + ['hours' => $data['hours'], 'description' => $finding->description, 'ask' => true]);
            $finding->update(['state' => 'proposed']);

            return $this->estimates->on($job->branch_id) && ! $job->no_charge_reason ? 'It is on the quotation now. Add the parts it needs too.' : 'It is on the job now. Add the parts it needs too.';
        });
    }

    public function later(JobFinding $finding): string
    {
        DB::transaction(function () use ($finding) {
            $this->estimates->advise($finding->jobCard, $finding->description, $finding->urgency);
            $finding->update(['state' => 'later']);
        });

        return 'Noted on the car for a later visit.';
    }

    public function dismiss(JobFinding $finding): string
    {
        $finding->update(['state' => 'dismissed']);
        JobCardEvent::note($finding->job_card_id, 'inspection', "Nothing to do: {$finding->description}");

        return 'Closed.';
    }

    private function assertOpen(JobCard $job): void
    {
        if (in_array($job->status, ['booked', 'completed', ...JobCard::OVER], true)) {
            throw new WorkshopException($job->status === 'booked' ? 'The car is not here yet.' : 'This job is finished. Nothing can be added to it.', 'inspection');
        }
    }
}
