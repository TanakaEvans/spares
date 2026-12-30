<?php

namespace App\Platform\Models;

class PlanVersion extends PlatformModel
{
    protected $table = 'plan_versions';

    protected $casts = ['features' => 'array', 'limits' => 'array', 'rules' => 'array', 'price_month' => 'float', 'price_year' => 'float', 'price_branch' => 'float', 'price_user' => 'float'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('A published plan version cannot be changed; publish a new one.'));
    }

    public function plan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
