<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A PC that may keep selling when the internet drops. */
class Till extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'name', 'code', 'secret', 'last_number', 'waiting', 'is_active', 'registered_by', 'last_seen_at'];

    protected $hidden = ['secret'];

    protected $casts = ['is_active' => 'boolean', 'last_number' => 'integer', 'waiting' => 'integer', 'last_seen_at' => 'datetime'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
