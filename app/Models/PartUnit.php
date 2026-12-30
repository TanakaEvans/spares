<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a part is bought: 1 drum = 208 litres. Stock is always kept in the selling unit. */
class PartUnit extends Model
{
    public $timestamps = false;

    protected $fillable = ['part_id', 'unit_id', 'factor', 'is_buying_default', 'barcode'];

    protected $casts = ['factor' => 'decimal:6', 'is_buying_default' => 'boolean'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_id');
    }
}
