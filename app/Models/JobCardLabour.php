<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardLabour extends Model
{
    protected $fillable = [
        'job_card_id', 'labour_code_id', 'technician_id', 'description',
        'hours', 'rate', 'line_total', 'cost', 'is_warranty', 'kit_id', 'kit_ref', 'kit_name', 'estimate_id', 'approved',
        'outside_by', 'expense_id', 'supplier_id',
    ];

    protected $casts = [
        'hours' => 'decimal:2',
        'rate' => 'decimal:2',
        'line_total' => 'decimal:2',
        'cost' => 'decimal:2',
        'is_warranty' => 'boolean',
        'approved' => 'boolean',
    ];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function labourCode(): BelongsTo
    {
        return $this->belongsTo(LabourCode::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** Another business did this and sent its bill. A cancelled bill does not count. */
    public function billCame(): bool
    {
        return $this->expense !== null && $this->expense->status !== 'cancelled';
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
