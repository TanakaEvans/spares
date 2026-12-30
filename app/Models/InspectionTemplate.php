<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What to look at, in the words of this workshop. */
class InspectionTemplate extends Model
{
    protected $fillable = ['name', 'items', 'is_active'];

    protected $casts = ['items' => 'array', 'is_active' => 'boolean'];
}
