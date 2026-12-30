<?php

namespace App\Fiscal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalDay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['opened_at' => 'datetime', 'open_sent_at' => 'datetime', 'closed_at' => 'datetime', 'close_sent_at' => 'datetime', 'accepted_at' => 'datetime',
        'closing' => 'array', 'answer' => 'array', 'day_no' => 'integer'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(FiscalReceipt::class);
    }
}
