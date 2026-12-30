<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CountryValue extends PlatformModel
{
    protected $table = 'country_values';

    protected $casts = ['starts_on' => 'date'];

    public function asker(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'asked_by');
    }
}
