<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something unusual that happened (docs/modules/10-system-administration/10.10-alerts.md). */
class Alert extends Model
{
    use BelongsToBranch;

    protected $fillable = ['kind', 'once', 'branch_id', 'message', 'amount', 'times', 'route', 'route_id', 'user_id', 'seen_at', 'seen_by'];

    protected $casts = ['amount' => 'decimal:2', 'seen_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function seenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seen_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function url(): ?string
    {
        return $this->route ? route($this->route, $this->route_id ?: [], false) : null;
    }
}
