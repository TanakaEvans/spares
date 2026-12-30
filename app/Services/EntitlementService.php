<?php

namespace App\Services;

use App\Platform\Models\Business;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\SubscriptionService;
use Illuminate\Support\Facades\Cache;

/**
 * What this business has paid for: features, limits and whether it may work.
 * An installation of its own (no tenancy), or a business without a
 * subscription (a private agreement), may do everything.
 */
class EntitlementService
{
    public function __construct(private readonly SubscriptionService $subscriptions, private readonly PlatformRules $rules, private readonly LicenceService $licences) {}

    public function allows(string $feature): bool
    {
        $state = $this->state();

        // A switch the plan does not mention is new: allowed until we decide.
        return $state === null || ! in_array($feature, $state['without'], true);
    }

    /** trial, active, late, limited, paused or closed */
    public function status(): string
    {
        return $this->state()['status'] ?? 'active';
    }

    /** Highest number allowed, null = no limit. */
    public function limit(string $what): ?int
    {
        return $this->state()['limits'][$what] ?? null;
    }

    public function state(): ?array
    {
        $business = tenant();
        if (! $business instanceof Business) {
            return $this->licences->state(); // on the shop's own PC
        }

        // Short, so a payment or a change made elsewhere shows within a minute.
        return Cache::remember('platform.state.'.today()->toDateString(), 30, fn () => $this->work($business)) ?: null;
    }

    public function forget(): void
    {
        Cache::forget('platform.state.'.today()->toDateString());
    }

    private function work(Business $business): array
    {
        $sub = $this->subscriptions->for($business->id);
        if (! $sub) {
            return [];
        }
        $bought = $sub->items->filter(fn ($i) => ! $i->ends_on?->lt(today()))->flatMap(fn ($i) => $i->addon->features)->all();
        $without = [];
        foreach (array_keys(config('features')) as $key) {
            $own = $this->rules->exception($business->id, 'feature', $key);
            $has = $own !== null ? $own === '1' : ($sub->planVersion->features[$key] ?? 'on') === 'on' || in_array($key, $bought, true);
            if (! $has) {
                $without[] = $key;
            }
        }

        return [
            'status' => $this->subscriptions->statusOn($sub),
            'plan' => $sub->planVersion->plan->name,
            'plan_key' => $sub->planVersion->plan->key,
            'without' => $without,
            'limits' => collect(array_keys(config('platform.limits')))->mapWithKeys(fn ($k) => [$k => $this->subscriptions->limit($sub, $k)])->all(),
            'trial_ends_on' => $sub->period_starts_on ? null : $sub->trial_ends_on?->toDateString(),
            'cancel_on' => $sub->cancel_on?->toDateString(),
            'owing' => round((float) PlatformInvoice::where('business_id', $business->id)->where('kind', 'invoice')->where('status', 'open')->selectRaw('sum(total - paid) as t')->value('t'), 2),
        ];
    }
}
