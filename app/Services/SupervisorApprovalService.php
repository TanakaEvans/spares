<?php

namespace App\Services;

use App\Exceptions\ApprovalDeniedException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Server-side supervisor overrides (2.1 rule 3): the approver's own
 * credentials are checked, their authority is the permission key for the
 * action (a registered route name, grantable per role), and the approval is
 * written to the audit stream. Nothing a browser sends is trusted on its own.
 */
class SupervisorApprovalService
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    /**
     * @throws ApprovalDeniedException
     */
    public function verify(?string $username, ?string $password, string $permission, ?int $requestedBy = null, ?string $rule = null, float $amount = 0, ?int $branch = null): User
    {
        $username = trim((string) $username);
        if ($username === '' || (string) $password === '') {
            throw new ApprovalDeniedException('A supervisor must enter their username and password to approve this.', $permission);
        }

        $approver = User::where('username', $username)->orWhere('email', $username)->first();

        if (! $approver || ! Hash::check((string) $password, $approver->password)) {
            Log::warning('approval.bad_credentials', ['username' => $username, 'permission' => $permission, 'requested_by' => $requestedBy]);
            throw new ApprovalDeniedException('Supervisor credentials were not recognised.', $permission);
        }

        if ($approver->status !== 'active' || $approver->locked_at) {
            throw new ApprovalDeniedException('That supervisor account is inactive or locked.', $permission);
        }

        if (! $approver->hasRouteAccess($permission)) {
            Log::warning('approval.no_authority', ['approver_id' => $approver->id, 'permission' => $permission]);
            throw new ApprovalDeniedException("{$approver->name} does not have authority to approve this.", $permission);
        }

        $steps = app(ApprovalSteps::class);
        if ($rule && ! $steps->mayFinish($approver, $rule, $amount, $branch)) {
            throw new ApprovalDeniedException("{$approver->name} may not approve this much here. Ask ".($steps->for($rule, $amount, $branch)->last()?->who() ?: 'somebody of this branch').'.', $permission);
        }
        if ($approver->id === $requestedBy && ! $steps->ownWork()) {
            throw new ApprovalDeniedException('Somebody else must approve this. You cannot approve your own work.', $permission);
        }

        return $approver;
    }

    /** Verify and write down in one call. `$rule`: the owner's rule it is above, so its steps count and it stands in the record of approvals. */
    public function approve(?string $username, ?string $password, string $permission, string $action, array $details = [], ?int $requestedBy = null, ?string $rule = null, float $amount = 0, ?int $branch = null, string $label = ''): User
    {
        $approver = $this->verify($username, $password, $permission, $requestedBy, $rule, $amount, $branch);
        if ($rule) {
            app(ApprovalService::class)->signedIn($rule, $branch, $label, $amount, $requestedBy, $approver);
        }

        $this->audit->record($action, null, null, $details + ['approved_by' => $approver->id, 'approver' => $approver->name],
            "Approved by {$approver->name}", $requestedBy);

        return $approver;
    }
}
