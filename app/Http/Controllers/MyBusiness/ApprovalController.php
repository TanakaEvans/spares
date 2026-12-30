<?php

namespace App\Http\Controllers\MyBusiness;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStandIn;
use App\Models\ApprovalStep;
use App\Models\User;
use App\Services\ApprovalList;
use App\Services\ApprovalService;
use App\Services\ApprovalSteps;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What waits for a yes, what was answered, who stands in, and the steps of the owner (10.15). */
class ApprovalController extends Controller
{
    private const FOR_OTHERS = 'my-business.rules.update';

    public function index(Request $request, ApprovalList $list, ApprovalSteps $steps): Response
    {
        $user = $request->user();
        $show = in_array($request->query('show'), ['answered', 'asked'], true) ? $request->query('show') : '';
        $others = $user->mayUse(self::FOR_OTHERS);

        return Inertia::render('MyBusiness/Approvals', [
            'show' => $show,
            'waiting' => $show === '' ? $list->waitingFor($user) : [],
            'rows' => $show === '' ? null : ApprovalRequest::reachable()->with('requestedBy:id,name', 'branch:id,name', 'answers.user:id,name', 'answers.forUser:id,name')
                ->when($show === 'asked', fn ($q) => $q->where('requested_by', $user->id), fn ($q) => $q->where('status', '!=', 'waiting'))
                ->latest('id')->pages(30)->withQueryString()->through(fn (ApprovalRequest $r) => $list->row($r, $user)),
            'away' => ApprovalStandIn::with('user:id,name', 'standIn:id,name')->fromDay('to_day', today())->when(! $others, fn ($q) => $q->where(fn ($x) => $x->where('user_id', $user->id)->orWhere('stand_in_id', $user->id)))
                ->orderBy('from_day')->get()->map(fn (ApprovalStandIn $s) => ['id' => $s->id, 'who' => $s->user->name, 'instead' => $s->standIn->name, 'from' => $s->from_day->toDateString(), 'to' => $s->to_day->toDateString(),
                    'mine' => $others || $s->user_id === $user->id]),
            'people' => $steps->people()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'me' => $user->id, 'for_others' => $others,
        ]);
    }

    public function decide(Request $request, ApprovalRequest $approval, ApprovalService $approvals): RedirectResponse
    {
        $data = $request->validate(['yes' => ['required', 'boolean'], 'answer' => ['nullable', 'string', 'max:255']]);
        $wasWaiting = $approval->status === 'waiting';
        try {
            $done = $approvals->decide($approval, $request->user(), (bool) $data['yes'], $data['answer'] ?? null);
        } catch (DomainException $e) { // it cannot be done any more; the question stays
            return back()->with('error', $e->userMessage());
        }
        if (! $wasWaiting) {
            return back()->with('warning', 'Somebody else already answered this.');
        }
        if ($done->status === 'waiting') {
            return back()->with('success', "Your yes is written down. Now {$done->currentStep()['who']} must say yes too: {$done->label}.");
        }

        return back()->with('success', $data['yes'] ? "Approved: {$done->label}." : "Not approved: {$done->label}. They get a message.");
    }

    public function away(Request $request, ApprovalSteps $steps, AuditLogService $audit): RedirectResponse
    {
        $people = $steps->people()->pluck('id')->all();
        $data = $request->validate([
            'user_id' => ['required', Rule::in($request->user()->mayUse(self::FOR_OTHERS) ? $people : [$request->user()->id])], 'stand_in_id' => ['required', 'different:user_id', Rule::in($people)],
            'from_day' => ['required', 'date'], 'to_day' => ['required', 'date', 'after_or_equal:from_day', 'after_or_equal:today'],
        ], ['stand_in_id.different' => 'Choose somebody else.', 'to_day.after_or_equal' => 'The last day is too early.']);
        $row = ApprovalStandIn::create($data);
        $audit->record('approval.stand_in', $row->user, null, ['instead' => $row->standIn->name, 'from' => $row->from_day->toDateString(), 'to' => $row->to_day->toDateString()], null, $request->user()->id);

        return back()->with('success', "{$row->standIn->name} says yes for {$row->user->name} on those days.");
    }

    public function back(Request $request, ApprovalStandIn $standIn, AuditLogService $audit): RedirectResponse
    {
        abort_unless($standIn->user_id === $request->user()->id || $request->user()->mayUse(self::FOR_OTHERS), 403);
        $audit->record('approval.stand_in_ended', $standIn->user, ['instead' => $standIn->standIn->name], null, null, $request->user()->id);
        $standIn->delete();

        return back()->with('success', "{$standIn->user->name} answers again.");
    }

    public function addStep(Request $request, ApprovalSteps $steps, AuditLogService $audit): RedirectResponse
    {
        $rules = array_keys(array_filter(config('business_rules'), fn ($r) => isset($r['approve']) && ($r['steps'] ?? true)));
        $data = $request->validate(['rule' => ['required', Rule::in($rules)], 'branch_id' => ['nullable', 'exists:branches,id'], 'above' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'who' => ['required', 'regex:/^[ru]\d+$/']], ['who.required' => 'Choose who.']);
        $id = (int) substr($data['who'], 1);
        $role = $data['who'][0] === 'r';
        // Somebody must be able to give this yes, or the work would wait for nobody.
        if ($steps->people()->filter(fn (User $u) => $role ? $u->roles->contains('id', $id) : $u->id === $id)->isEmpty()) {
            return back()->withErrors(['who' => 'Nobody there can open Approvals. Tick it under What each role can do.']);
        }
        $step = ApprovalStep::create(['rule' => $data['rule'], 'branch_id' => $data['branch_id'] ?? null, 'above' => $data['above'], $role ? 'role_id' : 'user_id' => $id]);
        $audit->record('approval.step_added', null, null, ['rule' => $step->rule, 'above' => $step->above, 'who' => $step->who()], null, $request->user()->id, $step->branch_id);

        return back()->with('success', 'Saved. It works for everything asked from now on.');
    }

    public function removeStep(Request $request, ApprovalStep $step, AuditLogService $audit): RedirectResponse
    {
        $audit->record('approval.step_removed', null, ['rule' => $step->rule, 'above' => $step->above, 'who' => $step->who()], null, null, $request->user()->id, $step->branch_id);
        $step->delete();

        return back()->with('success', 'Taken away.');
    }
}
