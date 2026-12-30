<?php

namespace App\Fiscal\Models;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The connection of one branch with the tax office. Its key is stored encrypted and never leaves the server. */
class FiscalDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['private_key', 'certificate'];

    protected $casts = ['private_key' => 'encrypted', 'live' => 'boolean', 'config' => 'array', 'config_at' => 'datetime', 'certificate_until' => 'date', 'starts_on' => 'date', 'next_try_at' => 'datetime',
        'last_global_no' => 'integer', 'device_no' => 'integer', 'tries' => 'integer'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(FiscalDay::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(FiscalReceipt::class);
    }

    /** From this day on every sale of the branch must be a fiscal sale. */
    public function counts(): bool
    {
        return $this->certificate !== null && $this->starts_on !== null && $this->starts_on->lte(today());
    }
}
