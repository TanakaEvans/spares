<?php

namespace App\Platform\Models;

class SubscriptionItem extends PlatformModel
{
    protected $table = 'subscription_items';

    protected $casts = ['price_month' => 'float', 'free_until' => 'immutable_date', 'ends_on' => 'immutable_date'];

    public function addon(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}
