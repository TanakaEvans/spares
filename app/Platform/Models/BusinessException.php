<?php

namespace App\Platform\Models;

class BusinessException extends PlatformModel
{
    protected $table = 'business_exceptions';

    protected $casts = ['until' => 'immutable_date'];
}
