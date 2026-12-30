<?php

namespace App\Platform\Models;

class Announcement extends PlatformModel
{
    protected $table = 'announcements';

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
