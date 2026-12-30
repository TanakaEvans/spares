<?php

namespace App\Platform\Http;

use App\Models\User;
use App\Platform\Models\Announcement;
use App\Platform\Models\SupportVisit;
use App\Platform\Services\PracticeService;
use App\Services\CountryService;
use App\Services\EntitlementService;
use App\Services\LimitService;
use Illuminate\Support\Facades\Cache;

/** What a hosted shop's screens show about us: payment notes for the owner, news, a visit from support. */
class ShopProps
{
    public function __construct(private readonly EntitlementService $plan, private readonly LimitService $limits) {}

    public function for(User $user): array
    {
        $state = $this->plan->state();
        $owner = $user->hasRole('Superuser') && ! $user->is_support;
        $visit = $user->is_support ? SupportVisit::find(session('support_visit')) : null;

        return [
            'status' => $state['status'] ?? 'active',
            // Only the owner hears about money, and never at the till.
            'owner' => $owner ? [
                'owing' => $state['owing'] ?? 0, 'trial_ends_on' => $state['trial_ends_on'] ?? null, 'cancel_on' => $state['cancel_on'] ?? null, 'nearly' => $state ? $this->limits->nearly() : [],
                'asks' => Cache::remember('platform.asks', 30, fn () => SupportVisit::where('business_id', tenant()->getTenantKey())->where('status', 'asked')->count()),
            ] : null,
            'practice' => tenant()->practice_of ? app(PracticeService::class)->props(tenant()) : null,
            'visit' => $visit ? ['until' => $visit->expires_at?->toIso8601String()] : null,
            'news' => Cache::remember('platform.news', 60, fn () => Announcement::where('starts_at', '<=', now())->where('ends_at', '>', now())->get()
                ->filter(fn ($a) => match ($a->audience) {
                    'plan' => $a->audience_value === ($state['plan_key'] ?? null),
                    'release' => $a->audience_value === tenant()->release,
                    'country' => $a->audience_value === app(CountryService::class)->code(),
                    default => true,
                })->map->only('id', 'title', 'body')->values()->all()),
        ];
    }
}
