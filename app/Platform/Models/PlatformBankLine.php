<?php

namespace App\Platform\Models;

class PlatformBankLine extends PlatformModel
{
    protected $table = 'platform_bank_lines';

    protected $casts = ['on_date' => 'immutable_date', 'amount' => 'float'];
}
