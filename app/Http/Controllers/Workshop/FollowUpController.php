<?php

namespace App\Http\Controllers\Workshop;

use App\Exceptions\WorkshopException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\WorkshopFollowUp;
use App\Services\FollowUpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Customers to call again: service due, advised work, how it was, licence disc. */
class FollowUpController extends Controller
{
    public function __construct(private readonly FollowUpService $followUps) {}

    public function index(Request $request): Response
    {
        $counts = $this->followUps->counts();
        $asked = $request->query('show');
        $show = is_string($asked) && isset(WorkshopFollowUp::KINDS[$asked]) ? $asked : (collect($counts)->filter()->keys()->first() ?? 'service');

        return Inertia::render('Workshop/FollowUps', $this->followUps->lists($show) + [
            'show' => $show, 'tabs' => collect(WorkshopFollowUp::KINDS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => $counts[$key]])->values(),
        ]);
    }

    public function contact(Request $request, CustomerVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(WorkshopFollowUp::KINDS))], 'channel' => ['nullable', 'in:whatsapp,phone'], 'answer' => ['required', 'in:asked,not_now,happy,problem'],
            'note' => ['nullable', 'string', 'max:900'], 'job_id' => ['nullable', 'integer'],
        ]);
        $job = isset($data['job_id']) ? JobCard::reachable()->findOrFail($data['job_id']) : null;
        try {
            $this->followUps->contact($data['kind'], $vehicle, $job, $data['channel'] ?? null, $data['answer'], $data['note'] ?? null, $request->user()->id);
        } catch (WorkshopException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return back()->with('success', ['asked' => 'Written down.', 'not_now' => 'You will see this car again later.', 'happy' => 'Good to hear.', 'problem' => 'The workshop sees it on the job.'][$data['answer']]);
    }

    /** The customer does not want these messages. */
    public function never(Customer $customer): RedirectResponse
    {
        $customer->update(['no_follow_ups' => true]);

        return back()->with('success', "{$customer->name} is on no list any more. You can change this on the customer's page.");
    }
}
