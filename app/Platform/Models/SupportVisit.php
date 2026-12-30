<?php

namespace App\Platform\Models;

class SupportVisit extends PlatformModel
{
    protected $table = 'support_visits';

    protected $casts = ['expires_at' => 'datetime', 'entry_expires_at' => 'datetime', 'entered_at' => 'datetime'];

    /** May someone of ours be inside right now? */
    public function isOpen(): bool
    {
        return $this->status === 'allowed' && $this->expires_at?->isFuture();
    }

    public function staff(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'platform_user_id');
    }

    public function visitor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'entered_by');
    }
}
