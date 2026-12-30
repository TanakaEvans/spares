<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something we use for years: a lift, a car, a computer (7.14). */
class FixedAsset extends Model
{
    use BelongsToBranch;

    protected $guarded = ['id'];

    protected $casts = ['bought_on' => 'date', 'first_month' => 'date', 'gone_on' => 'date', 'cost' => 'decimal:2', 'worth_at_end' => 'decimal:2', 'written_off_before' => 'decimal:2', 'gone_for' => 'decimal:2', 'months' => 'integer', 'branch_id' => 'integer'];

    public function writtenOffMonths(): HasMany
    {
        return $this->hasMany(AssetMonth::class)->orderBy('month');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class);
    }

    public function writtenOff(): float
    {
        return round((float) $this->written_off_before + (float) $this->writtenOffMonths->sum('amount'), 2);
    }

    public function worth(): float
    {
        return $this->gone_on ? 0.0 : round((float) $this->cost - $this->writtenOff(), 2);
    }
}
