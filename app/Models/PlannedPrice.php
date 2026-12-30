<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A price (without VAT) that starts on a later day. */
class PlannedPrice extends Model
{
    use Auditable;

    protected $fillable = ['price_list_id', 'part_id', 'price', 'from_day', 'applied_at', 'created_by'];

    protected $casts = ['price' => 'decimal:2', 'from_day' => 'date', 'applied_at' => 'datetime'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }
}
