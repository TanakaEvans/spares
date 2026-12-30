<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sale made without internet, as the till sent it. Kept even when it could not be saved as an invoice. */
class OfflineSale extends Model
{
    use BelongsToBranch;

    protected $fillable = ['till_id', 'branch_id', 'sale_key', 'number', 'sold_at', 'total', 'payload', 'status', 'document_id', 'remarks', 'seller_id', 'sent_by', 'checked_by', 'checked_at'];

    protected $casts = ['sold_at' => 'datetime', 'total' => 'decimal:2', 'payload' => 'array', 'remarks' => 'array', 'checked_at' => 'datetime'];

    /** Not saved, or saved with something a person should look at. */
    public function scopeToCheck(Builder $query): void
    {
        $query->whereNull('checked_at')->where(fn ($q) => $q->where('status', '!=', 'saved')->orWhereNotNull('remarks'));
    }

    public function till(): BelongsTo
    {
        return $this->belongsTo(Till::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'document_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
