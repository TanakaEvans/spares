<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer order for something we do not have: the deposit, and whether the goods are here. Written only by SpecialOrderService. */
class SpecialOrder extends Model
{
    use BelongsToBranch;

    protected $fillable = ['order_id', 'branch_id', 'deposit', 'deposit_method', 'deposit_state', 'received_by', 'status', 'here_on', 'told_on'];

    protected $casts = ['deposit' => 'decimal:2', 'here_on' => 'date', 'told_on' => 'date'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'order_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
