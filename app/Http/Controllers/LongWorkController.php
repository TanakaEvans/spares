<?php

namespace App\Http\Controllers;

use App\Models\LongWork;
use App\Services\Background;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The progress of long work. Everybody sees their own only. */
class LongWorkController extends Controller
{
    public function show(Request $request, int $work): Response
    {
        return Inertia::render('LongWork', ['work' => $this->state($this->mine($request, $work))]);
    }

    public function now(Request $request, int $work): JsonResponse
    {
        return response()->json($this->state($this->mine($request, $work)));
    }

    /** The program for long work is not running: do it here and wait for it. */
    public function here(Request $request, int $work, Background $background): RedirectResponse
    {
        @set_time_limit(0);
        $background->run($this->mine($request, $work));

        return redirect()->route('work.show', $work);
    }

    public function file(Request $request, int $work): BinaryFileResponse
    {
        $work = $this->mine($request, $work);
        abort_unless($work->file && is_file($path = $work->folder().'/'.$work->file), 404);

        return response()->download($path, $work->file_name, ['Cache-Control' => 'no-store']);
    }

    private function mine(Request $request, int $id): LongWork
    {
        return LongWork::mine($request->user())->findOrFail($id);
    }

    private function state(LongWork $work): array
    {
        $stopped = $work->stopped();

        return ['id' => $work->id, 'title' => $work->title, 'status' => $stopped ? 'failed' : $work->status, 'words' => $stopped ? 'It stopped before it was finished. Try again.' : $work->words,
            'link' => $work->link, 'file' => $work->file ? $work->file_name : null, 'waits' => $work->status === 'waiting' ? (int) $work->created_at->diffInSeconds(now()) : 0] + $work->progress();
    }
}
