<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Nightly counts of one business: used for limits and for spotting shops that need a call. */
class UsageSnapshot extends Model
{
    use CentralConnection;

    protected $table = 'usage_snapshots';

    protected $guarded = [];

    protected $casts = ['taken_on' => 'date', 'last_activity_at' => 'datetime'];
}
