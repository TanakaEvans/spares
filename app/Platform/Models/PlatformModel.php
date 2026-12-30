<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Base of everything in the central database. Written by our own code only, so nothing is guarded. */
abstract class PlatformModel extends Model
{
    use CentralConnection;

    protected $guarded = [];

    public function business(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }
}
