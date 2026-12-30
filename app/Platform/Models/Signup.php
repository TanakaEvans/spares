<?php

namespace App\Platform\Models;

class Signup extends PlatformModel
{
    protected $table = 'signups';

    protected $casts = ['expires_at' => 'datetime', 'finished_at' => 'datetime', 'terms_accepted_at' => 'datetime'];

    public function plan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
