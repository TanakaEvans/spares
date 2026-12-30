<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\ApprovalStandIn;
use App\Models\ApprovalStep;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Collection;

/** Who must say yes to what, and in which order (10.15). */
class ApprovalSteps
{
    public const DECIDE = 'my-business.approvals.decide';

    public function __construct(private readonly FeatureService $features, private readonly SettingsService $settings, private readonly BranchContext $branches) {}

    /** The steps that count for this amount, the smallest first. @return Collection<int, ApprovalStep> */
    public function for(string $rule, float $amount, Branch|int|null $branch = null): Collection
    {
        if (! $this->features->enabled('business.approvals')) {
            return collect();
        }
        $branch = $branch instanceof Branch ? $branch->id : $branch;
        $all = ApprovalStep::where('rule', $rule)->where(fn ($q) => $q->whereNull('branch_id')->when($branch, fn ($x) => $x->orWhere('branch_id', $branch)))->get();
        $own = $all->whereNotNull('branch_id');

        return ($own->isNotEmpty() ? $own : $all)->filter(fn (ApprovalStep $s) => $amount > (float) $s->above + 0.004)
            ->sortBy([['above', 'asc'], ['id', 'asc']])->values();
    }

    public function ownWork(): bool
    {
        return (bool) $this->settings->get('approvals.own_work');
    }

    /** May this person give the final yes alone, now, with their own login? The last step is the highest. */
    public function mayFinish(User $user, string $rule, float $amount, Branch|int|null $branch): bool
    {
        $last = $this->for($rule, $amount, $branch)->last();

        return $this->canGive($user, $last ? $this->copy($last) : null, $rule, $branch instanceof Branch ? $branch->id : $branch);
    }

    /** @return array{role_id:?int,user_id:?int,who:string} as it was when somebody asked */
    public function copy(ApprovalStep $step): array
    {
        return ['role_id' => $step->role_id, 'user_id' => $step->user_id, 'who' => $step->who()];
    }

    /** Null as step: anybody who may approve this kind. */
    public function canGive(User $user, ?array $step, string $rule, ?int $branch): bool
    {
        if ($step && $this->holders($step, $branch)->isNotEmpty()) {
            return $this->holders($step, $branch)->contains('id', $user->id);
        }

        return $user->mayUse(config("business_rules.{$rule}.approve")) && $this->branches->reaches($user, $branch);
    }

    /** Everybody who can answer this question now, without those who stand in. @return Collection<int, User> */
    public function askedNow(ApprovalRequest $request): Collection
    {
        $gone = $this->given($request);
        $free = fn (Collection $people) => $people->reject(fn (User $u) => $gone->contains($u->id) || ($u->id === $request->requested_by && ! $this->ownWork()))->values();
        $step = $request->currentStep();
        $people = $step ? $free($this->holders($step, $request->branch_id)) : collect();

        // Nobody (left) for this step: anybody who may approve this kind, so nothing waits for ever.
        return $people->isNotEmpty() ? $people : $free($this->active()->filter(fn (User $u) => $u->hasRouteAccess(config("business_rules.{$request->rule}.approve")) && $u->hasRouteAccess(self::DECIDE) && $this->branches->reaches($u, $request->branch_id)));
    }

    /** For whom does this person answer: themselves, somebody who is away, or nobody (null)? */
    public function answersFor(User $user, ApprovalRequest $request): ?User
    {
        if ($this->given($request)->contains($user->id) || ! $user->mayUse(self::DECIDE)) {
            return null;
        }
        $asked = $this->askedNow($request);
        if ($asked->contains('id', $user->id)) {
            return $user;
        }
        if ($user->id === $request->requested_by) {
            return null; // standing in for somebody never approves your own work
        }
        $away = ApprovalStandIn::today()->where('stand_in_id', $user->id)->pluck('user_id');

        return $asked->first(fn (User $u) => $away->contains($u->id));
    }

    /** Those who are asked, and who stands in for them today. @return Collection<int, User> */
    public function toTell(ApprovalRequest $request): Collection
    {
        $asked = $this->askedNow($request);
        $instead = ApprovalStandIn::today()->whereIn('user_id', $asked->pluck('id'))->with('standIn.roles')->get()->pluck('standIn')->filter(fn (?User $u) => $u?->status === 'active');

        return $asked->concat($instead)->unique('id')->reject(fn (User $u) => $u->id === $request->requested_by)->values();
    }

    /** People who may answer at all: they can be a step or stand in. @return Collection<int, User> */
    public function people(): Collection
    {
        return $this->active()->filter(fn (User $u) => $u->hasRouteAccess(self::DECIDE))->sortBy('name')->values();
    }

    /** One person gives one yes only, also for somebody else. @return Collection<int, int> */
    private function given(ApprovalRequest $request): Collection
    {
        return $request->exists ? $request->answers->flatMap(fn ($a) => [$a->user_id, $a->for_user_id])->filter()->unique()->values() : collect();
    }

    /** @return Collection<int, User> */
    private function holders(array $step, ?int $branch): Collection
    {
        return $this->active()->filter(fn (User $u) => ($step['user_id'] ? $u->id === (int) $step['user_id'] : $u->roles->contains('id', (int) $step['role_id'])) && $u->hasRouteAccess(self::DECIDE) && $this->branches->reaches($u, $branch))->values();
    }

    private function active(): Collection
    {
        return User::active()->where('is_support', false)->with('roles')->get();
    }
}
