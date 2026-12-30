<?php

namespace App\Platform\Services;

use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Addon;
use App\Platform\Models\Business;
use App\Platform\Models\DiscountCode;
use App\Platform\Models\PlanVersion;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\Subscription;
use App\Platform\Models\UsageSnapshot;
use App\Services\EntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a business is on, what it costs and whether it may work. The status is
 * always worked out from dates and payments (docs/product/11 §11.6), never set
 * by hand, so paying restores everything at once.
 */
class SubscriptionService
{
    public const LABELS = ['trial' => 'Trial', 'active' => 'Active', 'late' => 'Payment late', 'limited' => 'Limited', 'paused' => 'Paused', 'closed' => 'Closed'];

    public function __construct(private readonly PlatformRules $rules) {}

    public function start(Business $business, PlanVersion $version, string $period = 'month', ?int $partnerId = null, ?int $trialDays = null): Subscription
    {
        $sub = new Subscription(['business_id' => $business->id, 'plan_version_id' => $version->id, 'period' => $period, 'partner_id' => $partnerId]);
        $sub->setRelation('planVersion', $version);
        // A trial of 14 days that starts today ends in 13 days.
        $sub->trial_ends_on = today()->toImmutable()->addDays(($trialDays ?? $this->rules->int('trial_days', $sub)) - 1);
        $sub->save();
        app(UsageService::class)->people($business);

        return $this->refresh($sub);
    }

    public function for(string $businessId): ?Subscription
    {
        return Subscription::with('planVersion.plan', 'items.addon')->where('business_id', $businessId)->first();
    }

    public function statusOn(Subscription $sub, ?CarbonImmutable $day = null): string
    {
        $day ??= today()->toImmutable();
        if ($sub->closed_on?->lte($day) || $sub->cancel_on?->lt($day)) {
            return 'closed';
        }
        if ($sub->paused_at) {
            return 'paused';
        }
        $due = PlatformInvoice::where('business_id', $sub->business_id)->where('kind', 'invoice')->where('status', 'open')->min('due_on');
        $late = $due ? (int) CarbonImmutable::parse($due)->startOfDay()->diffInDays($day, false) : 0;

        return match (true) {
            $late >= $this->rules->int('paused_after_days', $sub) => 'paused',
            $late >= $this->rules->int('limited_after_days', $sub) => 'limited',
            $late > 0 => 'late',
            $sub->period_starts_on === null && $sub->trial_ends_on?->gte($day) => 'trial',
            default => 'active',
        };
    }

    /** Work the status out again and let the shop see it at once. */
    public function refresh(Subscription $sub): Subscription
    {
        $sub->update(['status' => $this->statusOn($sub)]);
        DB::connection('central')->afterCommit(fn () => Business::find($sub->business_id)?->within(fn () => app(EntitlementService::class)->forget()));

        return $sub;
    }

    // ── Price ────────────────────────────────────────────────────────────

    /**
     * What one period costs, before VAT and discount.
     *
     * @return list<array{label:string,amount:float}>
     */
    public function lines(Subscription $sub, ?PlanVersion $version = null, ?string $period = null, ?CarbonImmutable $from = null): array
    {
        $version ??= $sub->planVersion;
        $period ??= $sub->period;
        $from ??= today()->toImmutable();
        $months = $period === 'year' ? config('platform.year_months') : 1;
        $word = $period === 'year' ? 'a year' : 'a month';

        $lines = [['label' => "{$version->plan->name} plan, {$word}", 'amount' => $period === 'year' ? $version->price_year : $version->price_month]];
        foreach ([['branches', 'included_branches', 'price_branch', 'extra branch', 'extra branches'], ['users', 'included_users', 'price_user', 'extra person', 'extra people']] as [$what, $included, $price, $one, $many]) {
            $extra = max(0, $this->used($sub->business_id, $what) - $version->{$included});
            if ($extra > 0 && $version->{$price} > 0) {
                $lines[] = ['label' => "{$extra} ".($extra === 1 ? $one : $many), 'amount' => round($extra * $version->{$price} * $months, 2)];
            }
        }
        foreach ($sub->items()->with('addon')->get() as $item) {
            if ($item->ends_on?->lt($from) || $item->free_until?->gte($from)) {
                continue;
            }
            $lines[] = ['label' => "Add-on: {$item->addon->name}", 'amount' => round($item->price_month * $months, 2)];
        }

        return $lines;
    }

    public function price(Subscription $sub, ?PlanVersion $version = null, ?string $period = null): float
    {
        return round(array_sum(array_column($this->lines($sub, $version, $period), 'amount')), 2);
    }

    public function used(string $businessId, string $what): int
    {
        return (int) UsageSnapshot::where('business_id', $businessId)->latest('taken_on')->value($what);
    }

    /** The share of the paid period that is still to come (today included). */
    public function shareLeft(Subscription $sub): float
    {
        if (! $sub->period_starts_on || $sub->period_ends_on->lt(today())) {
            return 0.0;
        }
        $days = $sub->period_starts_on->diffInDays($sub->period_ends_on) + 1;
        $left = today()->toImmutable()->diffInDays($sub->period_ends_on) + 1;

        return min(1.0, $left / $days);
    }

    public function discount(Subscription $sub, float $amount, ?CarbonImmutable $on = null): float
    {
        $on ??= today()->toImmutable();

        return $sub->discount_pct > 0 && ($sub->discount_until === null || $sub->discount_until->gte($on)) ? round($amount * $sub->discount_pct / 100, 2) : 0.0;
    }

    // ── Changes ──────────────────────────────────────────────────────────

    /** @return array{when:string,on:string,pay_now:float,then:float} what a change of plan would do */
    public function preview(Subscription $sub, PlanVersion $to, string $period): array
    {
        $now = $this->price($sub);
        $then = $this->price($sub, $to, $period);
        $later = ['when' => 'later', 'on' => $sub->nextStart()->toDateString(), 'pay_now' => 0.0, 'then' => $then];
        if (! $sub->period_starts_on) {
            return ['when' => 'now', 'on' => today()->toDateString()] + $later;
        }
        // Another length of period, or a cheaper plan, waits for the end of what is paid.
        if ($period !== $sub->period || $then <= $now) {
            return $later;
        }
        $extra = round(($then - $now) * $this->shareLeft($sub), 2);

        return ['when' => 'now', 'on' => today()->toDateString(), 'pay_now' => round($extra - $this->discount($sub, $extra), 2), 'then' => $then];
    }

    public function changePlan(Subscription $sub, PlanVersion $to, string $period): Subscription
    {
        return DB::connection('central')->transaction(function () use ($sub, $to, $period) {
            $sub = Subscription::with('planVersion.plan')->lockForUpdate()->findOrFail($sub->id);
            if ($problem = $this->problem($sub, $to)) {
                throw new RefusedException($problem);
            }
            $plan = $this->preview($sub, $to, $period);
            $billing = app(BillingService::class);
            if ($plan['when'] === 'later') {
                $same = $to->id === $sub->plan_version_id && $period === $sub->period;
                $sub->update(['next_plan_version_id' => $same ? null : $to->id, 'next_period' => $same ? null : $period]);
            } else {
                $extra = round(($plan['then'] - $this->price($sub)) * $this->shareLeft($sub), 2);
                $sub->update(['plan_version_id' => $to->id, 'period' => $period, 'next_plan_version_id' => null, 'next_period' => null]);
                $sub->load('planVersion.plan');
                if ($extra > 0) {
                    $billing->extra($sub, "Change to {$to->plan->name} for the rest of this period", $extra);
                }
            }
            $billing->redoUpcoming($sub);

            return $this->refresh($sub);
        });
    }

    public function addAddon(Subscription $sub, Addon $addon, ?CarbonImmutable $freeUntil = null): void
    {
        if (! $this->canBuy($sub, $addon)) {
            throw new RefusedException("{$addon->name} cannot be added to this plan.");
        }
        DB::connection('central')->transaction(function () use ($sub, $addon, $freeUntil) {
            $sub = Subscription::with('planVersion.plan')->lockForUpdate()->findOrFail($sub->id);
            $item = $sub->items()->where('addon_id', $addon->id)->first();
            if ($item && ! $item->ends_on) {
                return; // already has it
            }
            if ($item && $item->ends_on->gte(today())) {
                $item->update(['ends_on' => null]); // changed their mind before it ended: already paid for
            } else {
                $item?->delete();
                $sub->items()->create(['addon_id' => $addon->id, 'price_month' => $addon->price_month, 'free_until' => $freeUntil]);
                $extra = round($addon->price_month * ($sub->period === 'year' ? config('platform.year_months') : 1) * $this->shareLeft($sub), 2);
                if ($extra > 0 && ! $freeUntil) {
                    app(BillingService::class)->extra($sub, "Add-on: {$addon->name}, rest of this period", $extra);
                }
            }
            app(BillingService::class)->redoUpcoming($sub);
            $this->refresh($sub);
        });
    }

    /** Stays until the end of what is paid; at once during a trial. */
    public function removeAddon(Subscription $sub, int $itemId): void
    {
        DB::connection('central')->transaction(function () use ($sub, $itemId) {
            $item = $sub->items()->findOrFail($itemId);
            $sub->period_starts_on ? $item->update(['ends_on' => $sub->period_ends_on]) : $item->delete();
            app(BillingService::class)->redoUpcoming($sub);
            $this->refresh($sub);
        });
    }

    /** Is this add-on for sale to somebody on this plan? */
    public function canBuy(Subscription $sub, Addon $addon): bool
    {
        $features = $sub->planVersion->features;

        return $addon->active && collect($addon->features)->every(fn ($k) => ($features[$k] ?? 'on') !== 'no');
    }

    public function cancel(Subscription $sub, string $reason): void
    {
        $last = $sub->period_starts_on ? $sub->period_ends_on : $sub->trial_ends_on;
        $sub->update(['cancel_on' => $last->max(today()), 'cancel_reason' => $reason, 'next_plan_version_id' => null, 'next_period' => null]);
        app(BillingService::class)->redoUpcoming($sub);
        $this->refresh($sub);
    }

    public function keep(Subscription $sub): void
    {
        if ($this->statusOn($sub) === 'closed') {
            throw new RefusedException('This business is already closed.');
        }
        $sub->update(['cancel_on' => null, 'cancel_reason' => null]);
        $this->refresh($sub);
    }

    public function pause(Subscription $sub, string $reason): void
    {
        $sub->update(['paused_at' => now(), 'pause_reason' => $reason]);
        $this->refresh($sub);
    }

    public function resume(Subscription $sub): void
    {
        $sub->update(['paused_at' => null, 'pause_reason' => null]);
        $this->refresh($sub);
    }

    public function extendTrial(Subscription $sub, int $days): void
    {
        if ($sub->period_starts_on) {
            throw new RefusedException('The trial is over; this shop is a paying customer.');
        }
        $sub->update(['trial_ends_on' => $sub->trial_ends_on->max(today())->addDays($days)]);
        app(BillingService::class)->redoUpcoming($sub);
        $this->refresh($sub);
    }

    public function useCode(Subscription $sub, string $code): void
    {
        DB::connection('central')->transaction(function () use ($sub, $code) {
            $found = DiscountCode::where('code', strtoupper(trim($code)))->lockForUpdate()->first();
            if (! $found || $found->expires_on?->lt(today()) || ($found->max_uses !== null && $found->used >= $found->max_uses)) {
                throw new RefusedException('That code does not work.');
            }
            if ($sub->discount_pct > 0 && ($sub->discount_until === null || $sub->discount_until->gte(today()))) {
                throw new RefusedException('You already have a discount.');
            }
            $found->increment('used');
            $this->giveDiscount($sub, $found->percent, $found->months);
        });
    }

    public function giveDiscount(Subscription $sub, float $percent, int $months): void
    {
        $from = $sub->period_starts_on ? today()->toImmutable() : $sub->nextStart();
        $sub->update(['discount_pct' => $percent, 'discount_until' => $percent > 0 ? $from->addMonthsNoOverflow($months)->subDay() : null]);
        app(BillingService::class)->redoUpcoming($sub);
    }

    // ── Limits ───────────────────────────────────────────────────────────

    /** Highest number allowed; null = no limit. Exception → plan + add-ons. */
    public function limit(Subscription $sub, string $what): ?int
    {
        $own = $this->rules->exception($sub->business_id, 'limit', $what);
        if ($own !== null) {
            return $own === '' ? null : (int) $own;
        }
        $limit = $sub->planVersion->limits[$what] ?? null;

        return $limit === null ? null : (int) $limit + (int) $sub->items->filter(fn ($i) => ! $i->ends_on?->lt(today()))->sum(fn ($i) => $i->addon->limits[$what] ?? 0);
    }

    /** Why this business does not fit in that plan, or null when it does. */
    public function problem(Subscription $sub, PlanVersion $to): ?string
    {
        foreach (['branches', 'users'] as $what) {
            $limit = $to->limits[$what] ?? null;
            if ($limit !== null && ($used = $this->used($sub->business_id, $what)) > $limit) {
                return "{$to->plan->name} allows {$limit} ".strtolower(config("platform.limits.{$what}")).", and this business has {$used}. Switch some off first.";
            }
        }

        return null;
    }
}
