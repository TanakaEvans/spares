<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardNote;
use App\Models\Technician;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Photos and findings on a job. The files stay with the branch, in the shop's own storage, so backups hold them. */
class JobNoteService
{
    public function add(JobCard $job, string $stage, ?string $text, ?UploadedFile $photo, bool $finding, ?Technician $by, ?int $userId): JobCardNote
    {
        $text = trim((string) $text) ?: null;
        if (! $text && ! $photo) {
            throw new WorkshopException('Write a few words or take a photo.', 'text');
        }
        // What a customer tells us afterwards still belongs to the job.
        if (in_array($job->status, ['booked', 'cancelled'], true) || ($stage !== 'done' && in_array($job->status, JobCard::OVER, true))) {
            throw new WorkshopException('Nothing can be added to this job now.', 'text');
        }
        $path = $photo?->store("jobs/{$job->branch_id}/{$job->id}", 'local') ?: null;
        if ($photo && ! $path) {
            throw new WorkshopException('The photo could not be saved. Try again.', 'photo');
        }
        try {
            $note = DB::transaction(fn () => JobCardNote::create(['job_card_id' => $job->id, 'technician_id' => $by?->id, 'user_id' => $userId, 'stage' => $stage, 'is_finding' => $finding, 'text' => $text, 'photo_path' => $path]));
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path); // nothing was saved, so its photo goes too
            }
            throw $e;
        }
        if ($finding) {
            User::active()->find($job->opened_by)?->notify(new SystemAlert('workshop.finding', ['label' => 'The mechanic found something', 'severity' => 'info'], [
                'title' => ($by?->name ?? 'The mechanic').' found something on '.($job->vehicle?->registration ?? $job->job_number),
                'message' => $text ?? 'See the photo on the job card.', 'url' => route('workshop.jobs.show', $job, false),
            ]));
        }

        return $note;
    }
}
