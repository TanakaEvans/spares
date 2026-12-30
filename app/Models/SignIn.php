<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One place where somebody is, or was, signed in. */
class SignIn extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seen_at' => 'datetime', 'ended_at' => 'datetime', 'work_account' => 'boolean', 'user_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
