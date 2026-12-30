<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;

/** A higher limit than the owner's rule allows waits for a yes; everything else on the customer is saved at once. */
class CreditLimits
{
    public function __construct(private readonly BusinessRules $rules, private readonly ApprovalService $approvals) {}

    /** What may be saved now: the new limit, or the old one when the new one must wait. */
    public function now(float $new, float $old, User $by): float
    {
        return $this->waits($new, $old, $by) ? $old : $new;
    }

    public function waits(float $new, float $old, User $by): bool
    {
        return $new > $old + 0.004 && $this->rules->over('credit_limit', $new) && ! $this->rules->passes($by, 'credit_limit', $new);
    }

    /** Call this after the customer is saved. */
    public function ask(Customer $customer, float $new, User $by): void
    {
        $this->approvals->ask('credit_limit', null, "Credit limit of {$customer->name}", $new, $by, $customer);
    }
}
