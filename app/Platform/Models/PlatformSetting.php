<?php

namespace App\Platform\Models;

class PlatformSetting extends PlatformModel
{
    protected $table = 'platform_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';
}
