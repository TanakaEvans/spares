<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** A database server that holds business databases. */
class DatabaseServer extends Model
{
    use CentralConnection;

    protected $table = 'database_servers';

    protected $guarded = [];

    protected $casts = ['accepts_new' => 'boolean'];
}
