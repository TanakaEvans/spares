<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\PriceHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends Model
{
    use Auditable;
    protected $fillable = ['price_list_id', 'part_id', 'price'];

    protected static function booted(): void
    {
        static::created(fn (self $i) => app(PriceHistory::class)->selling($i, null, (float) $i->price));
        static::updated(fn (self $i) => app(PriceHistory::class)->selling($i, (float) $i->getOriginal('price'), (float) $i->price));
        static::deleted(fn (self $i) => app(PriceHistory::class)->selling($i, (float) $i->price, null));
    }

    protected $casts = ['price' => 'decimal:2'];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
