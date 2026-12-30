<?php

namespace App\Services;

use App\Exceptions\CustomerTooLateException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\User;

/** The owner's rules (config/business_rules.php): is it on, what is the limit, who may say yes. */
class BusinessRules
{
    public function __construct(private readonly SettingsService $settings) {}

    public function isOn(string $rule, Branch|int|null $branch = null): bool
    {
        $switch = config("business_rules.{$rule}.on");

        return $switch === null || (bool) $this->settings->get($switch, $branch);
    }

    public function limit(string $rule, Branch|int|null $branch = null): float
    {
        return (float) $this->settings->get(config("business_rules.{$rule}.value"), $branch);
    }

    /** Is this amount above the rule? */
    public function over(string $rule, float $amount, Branch|int|null $branch = null): bool
    {
        return $this->isOn($rule, $branch) && $amount > $this->limit($rule, $branch) + 0.004;
    }

    /** With an amount, the steps above it count too (10.15). */
    public function mayApprove(?User $user, string $rule, ?float $amount = null, Branch|int|null $branch = null): bool
    {
        return $user !== null && ($amount === null ? $user->mayUse(config("business_rules.{$rule}.approve")) : app(ApprovalSteps::class)->mayFinish($user, $rule, $amount, $branch));
    }

    /** May this person do it without asking anybody? */
    public function passes(?User $user, string $rule, float $amount = 0, Branch|int|null $branch = null): bool
    {
        return app(ApprovalSteps::class)->ownWork() && $this->mayApprove($user, $rule, $amount, $branch);
    }

    /** How many percentage points this price is under the lowest: the amount of the rule *low price*. */
    public function pointsUnder(float $price, float $cost, Branch|int|null $branch = null, ?float $own = null): float
    {
        return $cost > 0 ? max(0, round(($this->lowestMarkup($branch, $own) ?? 0) - ($price / $cost - 1) * 100, 2)) : 0.0;
    }

    /** Is this price (before VAT, after discount) under the lowest the owner allows? */
    public function priceTooLow(float $price, float $cost, Branch|int|null $branch = null, ?float $own = null): bool
    {
        $lowest = $this->lowestMarkup($branch, $own);

        return $cost > 0 && $lowest !== null && $price < $cost * (1 + $lowest / 100) - 0.004;
    }

    /** At least this much on top of the cost; null = no lowest. `$own`: that of the price rule for this part, which goes first. */
    public function lowestMarkup(Branch|int|null $branch = null, ?float $own = null): ?float
    {
        return $own ?? ($this->isOn('low_price', $branch) ? $this->limit('low_price', $branch) : null);
    }

    /** @throws CustomerTooLateException */
    public function assertNotTooLate(Customer $customer): void
    {
        if (! $this->isOn('late_customers')) {
            return;
        }
        $oldest = collect(app(ArReceiptService::class)->openInvoices($customer))->min('due_date');
        $late = $oldest ? (int) now()->startOfDay()->diffInDays($oldest, false) * -1 : 0;
        if ($late > $this->limit('late_customers')) {
            throw new CustomerTooLateException($customer->name, $late);
        }
    }
}
