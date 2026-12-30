<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTakeLine extends Model
{
    protected $fillable = ['take_id', 'part_id', 'system_qty', 'system_at', 'counted_qty', 'unit_cost'];

    protected $casts = [
        'system_qty' => 'decimal:2',
        'system_at' => 'datetime',
        'counted_qty' => 'decimal:2',
        'unit_cost' => 'decimal:4',
    ];

    public function take(): BelongsTo
    {
        return $this->belongsTo(StockTake::class, 'take_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function counts(): HasMany
    {
        return $this->hasMany(StockTakeCount::class, 'line_id');
    }

    /** Counted with a phone: what should be there was read in that moment. */
    public function byPhone(): bool
    {
        return $this->counts->contains(fn (StockTakeCount $c) => $c->key !== null);
    }

    /** Goods went in or out between the first and the last shelf: the sum of the shelves cannot be trusted. */
    public function moved(): bool
    {
        return $this->counts->pluck('on_hand')->map(fn ($q) => (float) $q)->unique()->count() > 1;
    }
}
