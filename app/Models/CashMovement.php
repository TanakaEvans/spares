<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that moved between the till, petty cash, the bank and the owner. Written only by CashMovementService. */
class CashMovement extends Model
{
    use BelongsToBranch;

    protected $fillable = ['type', 'branch_id', 'from_account_id', 'to_account_id', 'amount', 'expected', 'counted', 'reference', 'note', 'gl_journal_id', 'created_by', 'cancelled_by', 'cancelled_at', 'currency', 'amount_fc', 'till_shift_id'];

    protected $casts = ['amount' => 'decimal:2', 'expected' => 'decimal:2', 'counted' => 'decimal:2', 'cancelled_at' => 'datetime'];

    public function from(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'from_account_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'to_account_id');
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
}
