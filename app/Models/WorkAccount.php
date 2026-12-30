<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The service with which people sign in (Microsoft, Google…). One for the whole business. */
class WorkAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['client_secret'];

    protected $casts = ['client_secret' => 'encrypted', 'only' => 'boolean'];
}
