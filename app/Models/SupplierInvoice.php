<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierInvoice extends Model
{
    use BelongsToBranch;

    /** A supplier's invoice belongs to the branch that received the goods. */
    public function branchIds(): array
    {
        return array_values(array_filter([(int) $this->grn?->branch_id]));
    }

    protected function limitToBranch(Builder $query, int|array $branch): void
    {
        $query->where(fn ($q) => $q->whereNull($query->qualifyColumn('grn_id'))->orWhereHas('grn', fn ($g) => $g->whereIn('branch_id', (array) $branch)));
    }

    protected $fillable = [
        'invoice_number', 'supplier_ref', 'supplier_id', 'grn_id',
        'invoice_date', 'due_date', 'subtotal', 'vat_amount', 'total',
        'status', 'dispute_reason', 'gl_journal_id', 'posted_at',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'posted_at' => 'datetime',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function grn(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class, 'grn_id');
    }

    public function glJournal(): BelongsTo
    {
        return $this->belongsTo(GlJournal::class, 'gl_journal_id');
    }

    /** Supplier payments allocated against this invoice. */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'supplier_invoice_id');
    }

    /** Amount settled by allocated payments. */
    public function paidAmount(): float
    {
        return round((float) $this->allocations->sum('amount'), 2);
    }
}
