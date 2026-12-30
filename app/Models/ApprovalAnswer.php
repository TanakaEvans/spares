<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A yes or a no to a question (10.15). Never changed. */
class ApprovalAnswer extends Model
{
    protected $fillable = ['approval_request_id', 'step', 'user_id', 'for_user_id', 'yes', 'answer'];

    protected $casts = ['yes' => 'boolean', 'step' => 'integer', 'user_id' => 'integer', 'for_user_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function forUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'for_user_id');
    }
}
