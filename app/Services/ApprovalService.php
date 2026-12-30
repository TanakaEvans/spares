<?php

namespace App\Services;

use App\Exceptions\ApprovalRefusedException;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Work above a rule waits here until everybody who must say yes has said it (10.15).
 * The last yes does the work at once, so nobody has to come back and press again.
 */
class ApprovalService
{
    public function __construct(
        private readonly ApprovalSteps $steps,
        private readonly AuditLogService $audit,
        private readonly StockMovementService $stock,
    ) {}

    public function ask(string $rule, ?int $branchId, string $label, float $amount, User $by, ?Model $subject = null, ?array $payload = null): ApprovalRequest
    {
        $request = DB::transaction(function () use ($rule, $branchId, $label, $amount, $by, $subject, $payload) {
            if ($subject) { // asked again after a change: the new question replaces the old one
                ApprovalRequest::whereMorphedTo('subject', $subject)->where('rule', $rule)->where('status', 'waiting')->delete();
            }
            $steps = $this->steps->for($rule, $amount, $branchId)->map(fn ($s) => $this->steps->copy($s));
            if ($this->steps->ownWork()) { // what they could say yes to themselves needs no second question
                $steps = $steps->reject(fn (array $s) => $s['user_id'] === $by->id || ($s['role_id'] && $by->roles->contains('id', $s['role_id'])));
            }

            return ApprovalRequest::create(['rule' => $rule, 'branch_id' => $branchId, 'label' => mb_substr($label, 0, 200), 'amount' => $amount, 'requested_by' => $by->id, 'status' => 'waiting',
                'subject_type' => $subject ? $subject::class : null, 'subject_id' => $subject?->getKey(), 'payload' => $payload, 'steps' => $steps->values()->all() ?: null, 'step' => 0, 'step_since' => now()]);
        });
        $this->tell($request);

        return $request;
    }

    /** A yes with a login on the spot, in the same record as the others. */
    public function signedIn(string $rule, ?int $branchId, string $label, float $amount, ?int $by, User $approver): ApprovalRequest
    {
        return DB::transaction(function () use ($rule, $branchId, $label, $amount, $by, $approver) {
            $request = ApprovalRequest::create(['rule' => $rule, 'branch_id' => $branchId, 'label' => mb_substr($label, 0, 200), 'amount' => $amount, 'requested_by' => $by, 'kind' => 'sign_in',
                'status' => 'approved', 'decided_by' => $approver->id, 'decided_at' => now()]);
            $request->answers()->create(['user_id' => $approver->id, 'yes' => true]);

            return $request;
        });
    }

    public function mayDecide(User $user, ApprovalRequest $request): bool
    {
        return $request->status === 'waiting' && $this->steps->answersFor($user, $request) !== null;
    }

    public function decide(ApprovalRequest $request, User $by, bool $yes, ?string $answer = null): ApprovalRequest
    {
        if ($request->status !== 'waiting') {
            abort_unless($by->mayUse(ApprovalSteps::DECIDE), 403);

            return $request;
        }
        abort_unless($this->mayDecide($by, $request), 403);
        if (! $yes && $request->rule === RequisitionService::RULE && blank($answer)) {
            throw new ApprovalRefusedException('Say why not, so they know what to change.');
        }

        [$request, $next] = DB::transaction(function () use ($request, $by, $yes, $answer) {
            $asked = $request->step;
            $request = ApprovalRequest::lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'waiting' || $request->step !== $asked) {
                return [$request, false]; // somebody was quicker
            }
            $for = $this->steps->answersFor($by, $request) ?? abort(403);
            $request->answers()->create(['step' => $request->step, 'user_id' => $by->id, 'for_user_id' => $for->id === $by->id ? null : $for->id, 'yes' => $yes, 'answer' => $answer]);
            $request->unsetRelation('answers');
            if ($yes && $request->step + 1 < count($request->steps ?? [])) {
                $request->update(['step' => $request->step + 1, 'step_since' => now(), 'reminded_at' => null]);
                $this->audit->record('approval.step', $request->subject, null, ['rule' => $request->rule, 'what' => $request->label, 'amount' => $request->amount, 'for' => $for->name], $answer, $by->id, $request->branch_id);

                return [$request, true];
            }
            if ($yes) {
                $this->carryOut($request, $by);
            } elseif ($request->rule === RequisitionService::RULE && $request->subject) {
                app(RequisitionService::class)->decline($request->subject, $by, $answer);
            }
            $request->update(['status' => $yes ? 'approved' : 'declined', 'decided_by' => $by->id, 'decided_at' => now(), 'answer' => $answer]);
            $this->audit->record($yes ? 'approval.approved' : 'approval.declined', $request->subject, null,
                ['rule' => $request->rule, 'what' => $request->label, 'amount' => $request->amount, 'for' => $for->name], $answer, $by->id, $request->branch_id);
            $request->requestedBy?->notify(new SystemAlert('approval.answered', ['label' => 'Approval', 'severity' => $yes ? 'info' : 'warning'], [
                'title' => $yes ? 'Approved' : 'Not approved', 'message' => $request->label.($answer ? ": {$answer}" : ''), 'url' => $this->url($request)]));

            return [$request, false];
        });
        if ($next) {
            $this->tell($request);
        }

        return $request;
    }

    /** Whoever asked does not need it any more. */
    public function withdraw(ApprovalRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $request = ApprovalRequest::lockForUpdate()->findOrFail($request->id);
            abort_unless($request->requested_by === $by->id, 403);
            if ($request->status === 'waiting') {
                $request->update(['status' => 'withdrawn', 'decided_at' => now()]);
                if ($request->subject instanceof PurchaseRequisition && $request->subject->status === 'waiting') {
                    $request->subject->update(['status' => 'draft']);
                }
                $this->audit->record('approval.withdrawn', $request->subject, null, ['rule' => $request->rule, 'what' => $request->label], null, $by->id, $request->branch_id);
            }
        });
    }

    /** Ask again where nobody answered. @return int how many questions */
    public function remind(int $hours): int
    {
        if ($hours <= 0) {
            return 0;
        }
        $late = ApprovalRequest::with('answers')->where('status', 'waiting')->whereRaw('COALESCE(reminded_at, step_since, created_at) <= ?', [now()->subHours($hours)->toDateTimeString()])->get();
        foreach ($late as $request) {
            $this->tell($request, true);
            $request->update(['reminded_at' => now()]);
        }

        return $late->count();
    }

    public function url(ApprovalRequest $request): ?string
    {
        return match ($request->subject_type) {
            PurchaseOrder::class => route('purchasing.orders.show', $request->subject_id),
            PurchaseRequisition::class => route('purchasing.requisitions.show', $request->subject_id),
            StockAdjustment::class => route('inventory.adjustments.show', $request->subject_id),
            Customer::class => route('customers.show', $request->subject_id),
            Expense::class => route('finance.expenses.show', $request->subject_id),
            default => null,
        };
    }

    private function tell(ApprovalRequest $request, bool $again = false): void
    {
        $this->steps->toTell($request)->each(fn (User $u) => $u->notify(new SystemAlert('approval.asked', ['label' => 'Approval', 'severity' => 'warning'], [
            'title' => $again ? 'Still needs your approval' : 'Needs your approval', 'message' => $request->label, 'url' => route('my-business.approvals.index')])));
    }

    private function carryOut(ApprovalRequest $request, User $by): void
    {
        $p = $request->payload;
        match ($request->rule) {
            'supplier_order' => $this->placeOrder($request),
            RequisitionService::RULE => app(RequisitionService::class)->approve($request->subject ?? throw new ApprovalRefusedException('This requisition is gone.'), $by),
            'stock_correction' => $request->subject()->associate($this->stock->postAdjustment($request->branch_id, $p['reason_code'], $p['lines'],
                trim(($p['notes'] ?? '')."\nApproved by {$by->name}."), $request->requested_by)),
            'credit_limit' => $this->raiseLimit($request),
            'expense' => $request->subject()->associate(app(ExpenseService::class)->record($p, $request->requestedBy ?? $by, approvedBy: $by)),
            default => throw new ApprovalRefusedException('This can only be approved with a login on the spot.'),
        };
    }

    private function placeOrder(ApprovalRequest $request): void
    {
        $order = PurchaseOrder::lockForUpdate()->findOrFail($request->subject_id);
        if ($order->status !== 'draft') {
            return;
        }
        if (abs((float) $order->total - (float) $request->amount) > 0.004) {
            throw new ApprovalRefusedException('This order was changed after somebody asked for your yes. It must be placed again first.');
        }
        $order->update(['status' => 'submitted']);
        app(RequisitionService::class)->ordered($order);
    }

    private function raiseLimit(ApprovalRequest $request): void
    {
        $customer = Customer::lockForUpdate()->findOrFail($request->subject_id);
        $customer->update(['credit_limit' => $request->amount]);
    }
}
