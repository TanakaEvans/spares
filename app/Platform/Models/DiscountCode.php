<?php

namespace App\Platform\Models;

class DiscountCode extends PlatformModel
{
    protected $table = 'discount_codes';

    protected $casts = ['percent' => 'float', 'expires_on' => 'date'];
}
