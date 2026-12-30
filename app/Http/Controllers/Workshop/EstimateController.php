<?php

namespace App\Http\Controllers\Workshop;

use App\Services\DocumentPaper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\JobCard;
use App\Models\JobCardEstimate;
use App\Models\VehicleAdvisedWork;
use App\Services\DocumentPdfService;
use App\Services\EstimateService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Estimates and the customer's answer, and work we advised for later (§6.5). */
class EstimateController extends Controller
{
    use StepsOnAJob;

    public function __construct(private readonly EstimateService $estimates) {}

    /** A part that is not on our list yet: a name and a price. */
    public function part(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:255'], 'qty' => ['required', 'numeric', 'gt:0', 'max:9999'], 'unit_price' => ['required', 'numeric', 'gte:0', 'max:99999999']]);

        return $this->tryTo($job, function () use ($job, $data, $request) {
            $this->estimates->addUnlisted($job, $data['description'], (float) $data['qty'], (float) $data['unit_price'], $request->user()->id);

            return 'Added to the estimate.';
        });
    }

    public function removeLine(JobCardEstimate $estimate, string $kind, int $line): RedirectResponse
    {
        return $this->tryTo($estimate->jobCard, function () use ($estimate, $kind, $line) {
            $this->estimates->removeLine($estimate, ($kind === 'part' ? $estimate->parts() : $estimate->labours())->findOrFail($line));

            return 'Taken off the estimate.';
        }, 'estimate');
    }

    public function send(Request $request, JobCardEstimate $estimate): RedirectResponse
    {
        $via = $request->validate(['via' => ['required', 'in:print,whatsapp']])['via'];

        return $this->tryTo($estimate->jobCard, function () use ($estimate, $via) {
            $this->estimates->sent($estimate, $via);

            return 'Marked as sent. When the customer answers, write it down here.';
        }, 'estimate');
    }

    public function answer(Request $request, JobCardEstimate $estimate): RedirectResponse
    {
        $data = $request->validate([
            'yes' => ['present', 'array'], 'yes.*' => ['string', 'max:40'],
            'name' => ['required', 'string', 'max:100'], 'via' => ['required', Rule::in(EstimateService::SAID_VIA)],
            'advise' => ['nullable', 'array'], 'advise.description' => ['required_with:advise', 'string', 'max:255'], 'advise.priority' => ['required_with:advise', Rule::in(array_keys(VehicleAdvisedWork::PRIORITIES))],
            'inspection_fee' => ['boolean'],
        ], ['name.required' => 'Who gave the answer?']);

        return $this->tryTo($estimate->jobCard, fn () => match ($this->estimates->decide($estimate, $data['yes'], $data, $request->user()->id)->status) {
            'approved' => 'The customer said yes. The work is on the job.',
            'part_approved' => 'Written down. Only what the customer wants is on the job.',
            default => 'The customer said no. Written down.',
        }, 'estimate');
    }

    public function agreed(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'limit' => ['nullable', 'numeric', 'gt:0', 'max:99999999']], ['name.required' => 'Who said yes?']);

        return $this->tryTo($job, function () use ($job, $data, $request) {
            $this->estimates->agreed($job, $data['name'], isset($data['limit']) ? (float) $data['limit'] : null, $request->user()->id);

            return 'Written down. You can start the job.';
        }, 'estimate');
    }

    public function print(JobCardEstimate $estimate, DocumentPaper $paper): Response
    {
        $this->sameBranch($estimate->jobCard);

        return $paper->pdf('estimate', $estimate)->stream("{$estimate->number}.pdf");
    }

    // ── Work for later ───────────────────────────────────────────────────

    public function advise(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:255'], 'priority' => ['required', Rule::in(array_keys(VehicleAdvisedWork::PRIORITIES))], 'amount_incl' => ['nullable', 'numeric', 'gte:0', 'max:99999999']]);

        return $this->tryTo($job, function () use ($job, $data) {
            $this->estimates->advise($job, $data['description'], $data['priority'], (float) ($data['amount_incl'] ?? 0));

            return 'Written down. It shows the next time this car is here.';
        }, 'advise');
    }

    public function takeUp(Request $request, JobCard $job, VehicleAdvisedWork $work): RedirectResponse
    {
        return $this->tryTo($job, function () use ($request, $job, $work) {
            $left = $this->estimates->takeUp($work, $job, $request->user()->id);

            return $left === [] ? ($work->lines ? 'The work is on this job.' : 'Marked as done on this job. Add the labour and parts below.') : 'The work is on this job. Still to buy: '.implode(', ', $left).'.';
        }, 'advise');
    }

    /** The owner of the car does not want it, or it was done elsewhere. */
    public function drop(VehicleAdvisedWork $work): RedirectResponse
    {
        if ($work->status === 'open') {
            $work->update(['status' => 'dropped']);
        }

        return back()->with('success', 'Taken off the list.');
    }
}
