<?php

namespace App\Models\Concerns;

use App\Services\LimitService;

/** Becoming active takes a place in the plan, whichever screen or import does it. */
trait CountsTowardsPlan
{
    abstract protected function planLimit(): string;

    protected static function bootCountsTowardsPlan(): void
    {
        static::saving(function (self $model) {
            $becomesActive = ($model->status ?? 'active') === 'active' && (! $model->exists || $model->isDirty('status'));
            if ($becomesActive && tenant() && ! ($model->is_support ?? false) && ($model->username ?? '') !== 'sparespro.support') {
                app(LimitService::class)->assertRoom($model->planLimit());
            }
        });
    }
}
