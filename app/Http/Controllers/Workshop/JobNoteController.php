<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\JobCard;
use App\Models\JobCardNote;
use App\Services\JobNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Photos and findings on the job card. */
class JobNoteController extends Controller
{
    use StepsOnAJob;

    public function store(Request $request, JobCard $job, JobNoteService $notes): RedirectResponse
    {
        $data = $request->validate(['text' => ['nullable', 'string', 'max:1000'], 'stage' => ['required', 'in:checkin,work,done'], 'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], ['photo.max' => 'This photo is too large.']);

        return $this->tryTo($job, function () use ($job, $data, $request, $notes) {
            $notes->add($job, $data['stage'], $data['text'] ?? null, $request->file('photo'), false, null, $request->user()->id);

            return 'Added.';
        }, 'text');
    }

    public function handled(JobCardNote $note): RedirectResponse
    {
        return $this->tryTo($note->jobCard, function () use ($note) {
            $note->update(['handled_at' => now()]);

            return 'Marked as done.';
        });
    }

    public function photo(JobCardNote $note): HttpResponse
    {
        $this->sameBranch($note->jobCard);
        abort_unless($note->photo_path && Storage::disk('local')->exists($note->photo_path), 404);

        return Storage::disk('local')->response($note->photo_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }
}
