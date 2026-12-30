<?php

namespace App\Models;

use App\Services\PriceHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPriceListItem extends Model
{
    protected $fillable = [
        'price_list_id', 'part_id', 'supplier_part_number', 'description',
        'cost_price', 'minimum_qty', 'carried',
    ];

    protected $casts = ['cost_price' => 'decimal:4', 'minimum_qty' => 'decimal:2', 'carried' => 'boolean'];

    protected static function booted(): void
    {
        static::created(fn (self $i) => app(PriceHistory::class)->cost($i, null, (float) $i->cost_price));
        static::updated(fn (self $i) => app(PriceHistory::class)->cost($i, (float) $i->getOriginal('cost_price'), (float) $i->cost_price));
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(SupplierPriceList::class, 'price_list_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
