<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Worked out by StockHealthService, for reading only; the stock ledger is the truth. */
class StockHealth extends Model
{
    use BelongsToBranch;

    public const STATES = ['little' => 'Too little', 'fast' => 'Fast movers', 'slow' => 'Slow', 'dead' => 'Dead', 'much' => 'Too much'];

    protected $table = 'stock_health';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['qty' => 'float', 'value' => 'float', 'sold' => 'float', 'profit' => 'float', 'per_day' => 'float', 'spare_qty' => 'float', 'spare_value' => 'float', 'last_sold_on' => 'date', 'worked_at' => 'datetime'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
