<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The stock moves that leave the store together, one for each branch. */
class DeliveryRun extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'status', 'driver', 'notes', 'created_by', 'left_at'];

    protected $casts = ['left_at' => 'datetime'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'run_id');
    }
}
