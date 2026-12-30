<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\JobCard;
use App\Models\JobCardCheck;
use App\Services\DocumentPdfService;
use App\Services\JobCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Check-in, final check and handing back; and the papers of a job. */
class JobCheckController extends Controller
{
    use StepsOnAJob;

    public function __construct(private readonly JobCheckService $checks) {}

    public function checkIn(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'answers' => ['present', 'array', 'max:60'], 'answers.*.item' => ['required', 'string', 'max:200'], 'answers.*.answer' => ['required', 'in:yes,no'],
            'fuel' => ['nullable', 'integer', 'between:0,4'], 'marks' => ['nullable', 'array', 'max:60'], 'marks.*.x' => ['required', 'numeric', 'between:0,100'], 'marks.*.y' => ['required', 'numeric', 'between:0,100'],
            'marks.*.kind' => ['required', Rule::in(array_keys(JobCardCheck::MARKS))], 'remarks' => ['nullable', 'string', 'max:1000'], 'signature' => ['nullable', 'string', 'max:400000'], 'signed_by' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->tryTo($job, function () use ($job, $data, $request) {
            $this->checks->checkIn($job, $data, $request->user()->id);

            return 'The car is checked in.';
        }, 'check');
    }

    public function final(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['answers' => ['present', 'array', 'max:60'], 'answers.*.item' => ['required', 'string', 'max:200'], 'answers.*.answer' => ['required', 'in:ok,not_here']]);

        return $this->tryTo($job, function () use ($job, $data, $request) {
            $this->checks->finalCheck($job, $data['answers'], $request->user()->id);

            return 'Checked and finished. Now make the invoice.';
        }, 'check');
    }

    public function collected(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['collected_by' => ['required', 'string', 'max:100'], 'returned' => ['nullable', 'string', 'max:500']], ['collected_by.required' => 'Write down who took the car.']);

        return $this->tryTo($job, function () use ($job, $data) {
            $this->checks->collected($job, $data['collected_by'], $data['returned'] ?? null);

            return 'The car is back with its owner.';
        }, 'check');
    }

    /** `what`: card (for the mechanic, without prices), checkin or release. */
    public function print(JobCard $job, string $what, DocumentPdfService $pdf): Response
    {
        $this->sameBranch($job);
        $check = JobCardCheck::with('outBy:id,name')->where('job_card_id', $job->id)->first();
        abort_if($what === 'checkin' && ! $check?->in_at, 404);
        abort_if($what === 'release' && ! in_array($job->status, ['invoiced', 'closed'], true), 404);
        $job->load('customer', 'vehicle.make', 'vehicle.model', 'technician', 'labours', 'parts.part:id,part_number', 'invoice:id,document_number');
        $signature = $check?->signature_path && Storage::disk('local')->exists($check->signature_path) ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($check->signature_path)) : null;

        return $pdf->render('print.job-paper', compact('job', 'check', 'what', 'signature') + ['finalItems' => $this->checks->on($job->branch_id) ? $this->checks->items('final', $job->branch_id) : []], $job->branch_id)->stream("{$job->job_number}-{$what}.pdf");
    }
}
