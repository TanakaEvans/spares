<?php

namespace App\Platform\Models;

class Partner extends PlatformModel
{
    protected $table = 'partners';

    protected $casts = ['commission_pct' => 'float', 'active' => 'boolean'];
}
