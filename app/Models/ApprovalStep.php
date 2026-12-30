<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One yes that is needed above an amount (10.15). */
class ApprovalStep extends Model
{
    protected $fillable = ['rule', 'branch_id', 'above', 'role_id', 'user_id'];

    protected $casts = ['above' => 'decimal:2', 'branch_id' => 'integer', 'role_id' => 'integer', 'user_id' => 'integer'];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function who(): string
    {
        return $this->user?->name ?? $this->role?->label() ?? '';
    }
}
