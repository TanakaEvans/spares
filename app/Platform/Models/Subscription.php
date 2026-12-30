<?php

namespace App\Platform\Models;

class Subscription extends PlatformModel
{
    protected $table = 'subscriptions';

    protected $casts = ['trial_ends_on' => 'immutable_date', 'period_starts_on' => 'immutable_date', 'period_ends_on' => 'immutable_date', 'paused_at' => 'datetime', 'cancel_on' => 'immutable_date', 'closed_on' => 'immutable_date', 'discount_until' => 'immutable_date', 'discount_pct' => 'float', 'credit' => 'float'];

    public function planVersion(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function nextPlanVersion(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function partner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SubscriptionItem::class);
    }

    /** The day the next period starts: the day after the trial or the paid period. */
    public function nextStart(): \Carbon\CarbonImmutable
    {
        return ($this->period_ends_on ?? $this->trial_ends_on)->addDay();
    }
}
