<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use BelongsToBranch;

    /** Both ends see it. */
    public function branchIds(): array
    {
        return [(int) $this->from_branch_id, (int) $this->to_branch_id];
    }

    protected function limitToBranch(Builder $query, int|array $branch): void
    {
        $query->where(fn ($q) => $q->whereIn('from_branch_id', (array) $branch)->orWhereIn('to_branch_id', (array) $branch));
    }

    protected $fillable = [
        'transfer_number', 'from_branch_id', 'to_branch_id', 'status',
        'created_by', 'notes', 'dispatched_at', 'received_at', 'sales_document_id', 'purchase_order_id', 'run_id',
    ];

    protected $casts = ['dispatched_at' => 'datetime', 'received_at' => 'datetime'];

    /** The invoice of the one company to the other, when the branches are of two companies. */
    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class, 'transfer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
