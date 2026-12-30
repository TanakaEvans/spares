<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** While `user` is away, `standIn` says yes for them (10.15). */
class ApprovalStandIn extends Model
{
    protected $fillable = ['user_id', 'stand_in_id', 'from_day', 'to_day'];

    protected $casts = ['from_day' => 'date', 'to_day' => 'date', 'user_id' => 'integer', 'stand_in_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function standIn(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stand_in_id');
    }

    public function scopeToday(Builder $query): void
    {
        $query->untilDay('from_day', today())->fromDay('to_day', today());
    }
}
