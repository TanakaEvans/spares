<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money that went out for something other than stock. Written only by ExpenseService. */
class Expense extends Model
{
    use Auditable, BelongsToBranch, SoftDeletes;

    protected static array $auditEvents = ['created', 'updated'];

    public const PAID_FROM = ['till' => 'Till', 'petty' => 'Petty cash', 'bank' => 'Bank', 'owner' => "Owner's pocket", 'later' => 'Not paid yet'];

    protected $fillable = [
        'expense_number', 'branch_id', 'expense_date', 'due_date', 'gl_account_id', 'supplier_id', 'payee',
        'amount_excl', 'vat_amount', 'total', 'paid_from', 'paid_account_id', 'reference', 'note', 'slip_path', 'status',
        'gl_journal_id', 'repeating_bill_id', 'approved_by', 'created_by', 'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'expense_date' => 'date', 'due_date' => 'date', 'cancelled_at' => 'datetime',
        'amount_excl' => 'decimal:2', 'vat_amount' => 'decimal:2', 'total' => 'decimal:2',
    ];

    public function kind(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function paidAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'paid_account_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(GlJournal::class, 'gl_journal_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payable_id')->where('payable_type', self::class);
    }

    public function paidAmount(): float
    {
        return round((float) $this->allocations()->sum('amount'), 2);
    }

    public function paidTo(): ?string
    {
        return $this->supplier?->name ?? $this->payee;
    }
}
