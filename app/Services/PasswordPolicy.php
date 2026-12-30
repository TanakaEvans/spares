<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Validation\Rules\Password;

/** The business's own password rules (security.password_*), in one place. */
class PasswordPolicy
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function rule(): Password
    {
        $rule = Password::min((int) $this->settings->get('security.password_min_length'))->letters();
        if ($this->settings->get('security.password_require_mixed_case')) {
            $rule->mixedCase();
        }
        if ($this->settings->get('security.password_require_number')) {
            $rule->numbers();
        }

        return $rule;
    }

    public function expiresAt(): ?CarbonInterface
    {
        $days = (int) $this->settings->get('security.password_expiry_days');

        return $days > 0 ? now()->addDays($days) : null;
    }
}
