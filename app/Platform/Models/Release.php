<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** What happened when a business was updated. */
class Release extends Model
{
    use CentralConnection;

    protected $table = 'releases';

    protected $guarded = [];
}
