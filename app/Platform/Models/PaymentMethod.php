<?php

namespace App\Platform\Models;

class PaymentMethod extends PlatformModel
{
    protected $table = 'payment_methods';

    protected $casts = ['token' => 'encrypted'];

    protected $hidden = ['token'];
}
