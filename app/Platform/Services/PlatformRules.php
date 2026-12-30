<?php

namespace App\Platform\Services;

use App\Platform\Models\BusinessException;
use App\Platform\Models\PlatformSetting;
use App\Platform\Models\Subscription;

/** Our rules and details: one business → its plan → the console → the starting value. */
class PlatformRules
{
    public function get(string $rule, ?Subscription $for = null): string
    {
        $value = null;
        if ($for) {
            $value = $this->exception($for->business_id, 'rule', $rule) ?? $for->planVersion->rules[$rule] ?? null;
            if ($value === null && $rule === 'trial_days') {
                $value = $for->planVersion->trial_days;
            }
        }

        return (string) ($value ?? PlatformSetting::find("rule.{$rule}")?->value ?? config("platform.rules.{$rule}.default"));
    }

    /** Also right for a shop of ours that has no plan. */
    public function forShop(string $businessId, string $rule): string
    {
        return $this->exception($businessId, 'rule', $rule) ?? $this->get($rule, Subscription::where('business_id', $businessId)->latest('id')->first());
    }

    public function int(string $rule, ?Subscription $for = null): int
    {
        return (int) $this->get($rule, $for);
    }

    /** @return list<int> */
    public function days(string $rule, ?Subscription $for = null): array
    {
        return array_map('intval', array_filter(explode(',', $this->get($rule, $for)), 'strlen'));
    }

    public function detail(string $key): string
    {
        return (string) (PlatformSetting::find("detail.{$key}")?->value ?? config("platform.details.{$key}.default"));
    }

    public function set(string $kind, string $key, ?string $value): void
    {
        PlatformSetting::updateOrCreate(['key' => "{$kind}.{$key}"], ['value' => $value]);
    }

    public function exception(string $businessId, string $kind, string $key): ?string
    {
        return BusinessException::where(['business_id' => $businessId, 'kind' => $kind, 'key' => $key])
            ->where(fn ($q) => $q->whereNull('until')->orWhereDate('until', '>=', today()))->value('value');
    }

    /** One of our own prices as a person reads it. `$sign`: that of an invoice made earlier. */
    public function money(float $amount, int $decimals = 2, ?string $sign = null): string
    {
        return ($sign ?? $this->detail('currency')).' '.number_format($amount, $decimals, '.', ' ');
    }

    /** VAT we charge: none until we have a VAT number. */
    public function vatRate(): float
    {
        return $this->detail('vat_number') === '' ? 0.0 : (float) $this->detail('vat_rate');
    }
}
