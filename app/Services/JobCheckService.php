<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Models\JobCardCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Check-in, final check and handing the car back. What a customer signed is never changed. */
class JobCheckService
{
    public function __construct(private readonly SettingsService $settings, private readonly FeatureService $features) {}

    public function on(int $branchId): bool
    {
        return $this->features->enabled('workshop.checklists', $branchId);
    }

    /** @param 'checkin'|'final' $which @return list<string> one question on each line of the setting */
    public function items(string $which, int $branchId): array
    {
        return collect(preg_split('/\R/', (string) $this->settings->get($which === 'final' ? 'workshop.final_checklist' : 'workshop.checkin_checklist', $branchId)))
            ->map(fn (string $l) => trim($l))->filter()->unique()->values()->all();
    }

    /** @param array{answers:list<array{item:string,answer:string}>, fuel?:?int, marks?:?list<array>, remarks?:?string, signature?:?string, signed_by?:?string} $data */
    public function checkIn(JobCard $job, array $data, ?int $userId): void
    {
        $this->assertOn($job);
        if (in_array($job->status, ['booked', 'completed', ...JobCard::OVER], true)) {
            throw new WorkshopException($job->status === 'booked' ? 'The car is not here yet.' : 'This job is finished.', 'check');
        }
        $path = $this->keepSignature($job, $data['signature'] ?? null);
        try {
            DB::transaction(function () use ($job, $data, $userId, $path) {
                $check = $this->locked($job);
                if ($check->signature_path) {
                    throw new WorkshopException('The customer has signed this already. It cannot be changed.', 'check');
                }
                $check->fill(['in_answers' => $this->only($data['answers'], ['yes', 'no']), 'fuel' => $data['fuel'] ?? null, 'marks' => array_values($data['marks'] ?? []), 'remarks' => $data['remarks'] ?? null,
                    'signature_path' => $path, 'signed_by' => $path ? ($data['signed_by'] ?? null) ?: $job->customer?->name : null, 'in_by' => $userId, 'in_at' => now()])->save();
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    /** Everything on the list is in order: the job is finished. */
    public function finalCheck(JobCard $job, array $answers, ?int $userId): void
    {
        $this->assertOn($job);
        DB::transaction(function () use ($job, $answers, $userId) {
            $given = collect($this->only($answers, ['ok', 'not_here']));
            $open = collect($this->items('final', $job->branch_id))->diff($given->pluck('item'));
            if ($open->isNotEmpty()) {
                throw new WorkshopException('Not checked yet: '.$open->implode(', ').'.', 'check');
            }
            $this->locked($job)->fill(['out_answers' => $given->all(), 'out_by' => $userId, 'out_at' => now()])->save();
            app(JobCardService::class)->transition($job, 'completed', $userId);
        });
    }

    /** Must somebody check this job before it is finished? */
    public function needed(int $branchId): bool
    {
        return $this->on($branchId) && $this->items('final', $branchId) !== [];
    }

    public function assertChecked(JobCard $job): void
    {
        if ($this->needed($job->branch_id) && ! JobCardCheck::where('job_card_id', $job->id)->whereNotNull('out_at')->exists()) {
            throw new WorkshopException('Do the final check first.', 'status');
        }
    }

    /** The car leaves. Every workshop writes this down, with checklists or without. */
    public function collected(JobCard $job, string $by, ?string $returned): void
    {
        if (! in_array($job->status, ['invoiced', 'closed'], true)) {
            throw new WorkshopException('Make the invoice first.', 'check');
        }
        DB::transaction(function () use ($job, $by, $returned) {
            $check = $this->locked($job);
            if ($check->collected_at) {
                throw new WorkshopException('This car was collected already.', 'check');
            }
            $check->fill(['collected_by' => $by, 'returned' => $returned, 'collected_at' => now()])->save();
        });
    }

    private function locked(JobCard $job): JobCardCheck
    {
        JobCard::whereKey($job->id)->lockForUpdate()->first();

        return JobCardCheck::firstOrNew(['job_card_id' => $job->id]);
    }

    private function assertOn(JobCard $job): void
    {
        if (! $this->on($job->branch_id)) {
            throw new WorkshopException('Checklists are switched off.', 'check');
        }
    }

    /** @return list<array{item:string,answer:string}> */
    private function only(array $answers, array $allowed): array
    {
        return collect($answers)->filter(fn ($a) => in_array($a['answer'] ?? null, $allowed, true))->map(fn ($a) => ['item' => (string) $a['item'], 'answer' => $a['answer']])->values()->all();
    }

    /** The screen sends the signature as a small PNG picture. */
    private function keepSignature(JobCard $job, ?string $data): ?string
    {
        if (! $data) {
            return null;
        }
        $png = str_starts_with($data, 'data:image/png;base64,') ? base64_decode(substr($data, 22), true) : false;
        $size = $png ? @getimagesizefromstring($png) : false;
        if (! $size || $size[2] !== IMAGETYPE_PNG || $size[0] > 2000 || $size[1] > 2000) {
            throw new WorkshopException('The signature could not be read. Sign again.', 'signature');
        }
        $path = "jobs/{$job->branch_id}/{$job->id}/signature-".Str::random(20).'.png';
        if (! Storage::disk('local')->put($path, $png)) {
            throw new WorkshopException('The signature could not be saved. Try again.', 'signature');
        }

        return $path;
    }
}
