<?php

namespace App\Platform\Models;

class BusinessNote extends PlatformModel
{
    protected $table = 'business_notes';

    public function author(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'platform_user_id');
    }
}
