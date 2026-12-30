<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Somebody who works for a customer and orders online. Never a user of the shop: no roles, no permissions. */
class PortalUser extends Authenticatable
{
    use BelongsToBranch;

    protected $fillable = ['customer_id', 'branch_id', 'name', 'login', 'password', 'is_active', 'link_hash', 'link_until', 'failed_attempts', 'locked_at', 'signed_out_at', 'last_seen_at', 'invited_by'];

    protected $hidden = ['password', 'link_hash'];

    protected $casts = ['password' => 'hashed', 'is_active' => 'boolean', 'link_until' => 'datetime', 'locked_at' => 'datetime', 'signed_out_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function welcome(): bool
    {
        return $this->is_active && $this->customer?->is_active && ! $this->customer->is_walk_in;
    }

    /** No "remember me" on the portal. */
    public function getRememberTokenName(): string
    {
        return '';
    }
}
