<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostSale extends Model
{
    use BelongsToBranch;

    /** What the counter may choose. `not_found` is written by the search itself. */
    public const REASONS = ['not_stocked' => 'We do not sell it', 'out_of_stock' => 'None in stock', 'too_expensive' => 'Too expensive', 'wrong_part' => 'Not the right part'];

    protected $fillable = ['branch_id', 'part_id', 'search_text', 'reason', 'qty', 'price_at_time', 'vehicle', 'user_id'];

    protected $casts = ['qty' => 'decimal:2', 'price_at_time' => 'decimal:2'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
