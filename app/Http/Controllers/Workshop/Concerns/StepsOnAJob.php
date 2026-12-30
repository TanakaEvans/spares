<?php

namespace App\Http\Controllers\Workshop\Concerns;

use App\Exceptions\DomainException;
use App\Exceptions\WorkshopException;
use App\Models\JobCard;
use App\Services\BranchContext;
use Closure;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/** A small step on a job: is it our branch, did it work, and where does the form show why not. */
trait StepsOnAJob
{
    /** @param  Closure(): string  $do  gives back what to tell the user */
    private function tryTo(JobCard $job, Closure $do, string $field = 'part'): RedirectResponse
    {
        $this->sameBranch($job);
        try {
            return back()->with('success', $do());
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors([$field => $e->userMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors([$field => $e->getMessage()]);
        }
    }

    /** The id of a line says nothing about its branch, so ask. */
    private function sameBranch(JobCard $job): void
    {
        $mine = app(BranchContext::class)->reachable();
        abort_if($mine !== null && ! in_array($job->branch_id, $mine, true), 403, 'This job is at another branch.');
    }
}
