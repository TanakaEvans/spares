<?php

namespace App\Platform\Models;

class Addon extends PlatformModel
{
    protected $table = 'addons';

    protected $casts = ['features' => 'array', 'limits' => 'array', 'price_month' => 'float', 'active' => 'boolean'];
}
