<?php

namespace App\Platform\Models;

class PlatformApproval extends PlatformModel
{
    protected $table = 'platform_approvals';

    protected $casts = ['details' => 'array'];

    public function asker(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'asked_by');
    }
}
