<?php

namespace App\Platform\Models;

/** One day of one business with agreed service: minutes watched and minutes it did not answer. */
class ServiceDay extends PlatformModel
{
    protected $table = 'service_days';

    protected $casts = ['day' => 'date:Y-m-d', 'faults' => 'array'];
}
