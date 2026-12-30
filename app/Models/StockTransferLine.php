<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferLine extends Model
{
    protected $fillable = ['transfer_id', 'part_id', 'qty', 'unit_cost', 'price'];

    protected $casts = ['qty' => 'decimal:2', 'unit_cost' => 'decimal:4'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'transfer_id');
    }
}
