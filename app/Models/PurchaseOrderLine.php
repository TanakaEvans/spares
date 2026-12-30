<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    protected $fillable = [
        'po_id', 'part_id', 'supplier_part_number', 'description',
        'qty_ordered', 'unit_cost', 'line_total', 'qty_received',
        'buy_unit', 'buy_factor', 'customer_line_id', 'job_part_id', 'requisition_line_id',
    ];

    protected $casts = [
        'qty_ordered' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'line_total' => 'decimal:2',
        'qty_received' => 'decimal:2',
        'buy_factor' => 'decimal:6',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id');
    }

    /** The customer order this was bought for. */
    public function customerLine(): BelongsTo
    {
        return $this->belongsTo(SalesDocumentLine::class, 'customer_line_id');
    }

    /** The job this was bought for. */
    public function jobPart(): BelongsTo
    {
        return $this->belongsTo(JobCardPart::class, 'job_part_id');
    }

    /** What somebody asked for, when it was bought for a requisition. */
    public function requisitionLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisitionLine::class, 'requisition_line_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
