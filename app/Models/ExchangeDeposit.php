<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money held until the customer brings the old unit. Written only by ExchangeDepositService. */
class ExchangeDeposit extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id', 'invoice_id', 'customer_id', 'part_id', 'qty', 'unit_amount', 'amount', 'status', 'credit_note_id',
        'gl_journal_id', 'unit_in_on', 'unit_out_on', 'unit_out_to', 'closed_by',
    ];

    protected $casts = ['qty' => 'decimal:2', 'unit_amount' => 'decimal:2', 'amount' => 'decimal:2', 'unit_in_on' => 'date', 'unit_out_on' => 'date'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'invoice_id');
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'credit_note_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
