<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\User;

/** Questions for approval as the screens show them. */
class ApprovalList
{
    public function __construct(private readonly ApprovalService $approvals, private readonly ApprovalSteps $steps) {}

    /** What waits for this person, the oldest first. */
    public function waitingFor(User $user): array
    {
        if (! $user->mayUse(ApprovalSteps::DECIDE)) {
            return [];
        }

        return ApprovalRequest::reachable()->with('requestedBy:id,name', 'branch:id,name', 'answers.user:id,name', 'answers.forUser:id,name')->where('status', 'waiting')->oldest('id')->get()
            ->filter(fn (ApprovalRequest $r) => $this->approvals->mayDecide($user, $r))
            ->map(fn (ApprovalRequest $r) => $this->row($r, $user))->values()->all();
    }

    public function row(ApprovalRequest $r, User $user): array
    {
        $rule = config("business_rules.{$r->rule}") ?? [];
        $for = $r->status === 'waiting' ? $this->steps->answersFor($user, $r) : null;
        $url = $r->subject_id ? $this->approvals->url($r) : null;

        return [
            'id' => $r->id, 'label' => $r->label, 'amount' => (float) $r->amount, 'percent' => $this->percent($rule), 'by' => $r->requestedBy?->name, 'branch' => $r->branch?->name,
            'when' => $r->created_at->diffForHumans(), 'url' => $url, 'notes' => $r->payload['notes'] ?? $r->payload['note'] ?? null, 'status' => $r->status, 'say_why' => $r->rule === RequisitionService::RULE, 'on_the_spot' => $r->kind === 'sign_in',
            'for' => $for && $for->id !== $user->id ? $for->name : null, 'next' => $r->status === 'waiting' ? ($r->currentStep()['who'] ?? null) : null,
            'then' => $r->status === 'waiting' ? array_column(array_slice($r->steps ?? [], $r->step + 1), 'who') : [],
            'answers' => $r->answers->map(fn ($a) => ['who' => $a->user?->name, 'for' => $a->forUser?->name, 'yes' => $a->yes, 'why' => $a->answer, 'at' => $a->created_at->toIso8601String()])->all()
                ?: ($r->decided_at ? [['who' => $r->decidedBy?->name, 'for' => null, 'yes' => $r->status === 'approved', 'why' => $r->answer, 'at' => $r->decided_at->toIso8601String()]] : []),
        ];
    }

    private function percent(array $rule): bool
    {
        return isset($rule['value']) && (config('settings_registry')[$rule['value']]['type'] ?? null) === 'percent';
    }
}
