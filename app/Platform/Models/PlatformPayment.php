<?php

namespace App\Platform\Models;

class PlatformPayment extends PlatformModel
{
    protected $table = 'platform_payments';

    protected $casts = ['received_on' => 'immutable_date', 'amount' => 'float', 'used_for' => 'array'];
}
