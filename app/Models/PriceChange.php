<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of a typed selling price or of the cost at a supplier. Only added, never changed. */
class PriceChange extends Model
{
    protected $fillable = ['part_id', 'kind', 'price_list_id', 'supplier_id', 'old', 'new', 'user_id'];

    protected $casts = ['old' => 'float', 'new' => 'float'];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
