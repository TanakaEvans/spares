<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One part somebody asked for. How far it is comes from the supplier orders, in selling units. */
class PurchaseRequisitionLine extends Model
{
    /** On supplier orders. Of an order that was cancelled or closed only what came in counts. */
    private const ORDERED = "(select coalesce(sum((case when o.status in ('cancelled', 'closed') then l.qty_received else l.qty_ordered end) * coalesce(l.buy_factor, 1)), 0)
        from purchase_order_lines l join purchase_orders o on o.id = l.po_id where l.requisition_line_id = purchase_requisition_lines.id)";

    private const RECEIVED = '(select coalesce(sum(l.qty_received * coalesce(l.buy_factor, 1)), 0) from purchase_order_lines l where l.requisition_line_id = purchase_requisition_lines.id)';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['qty' => 'decimal:2', 'estimated_cost' => 'decimal:4', 'ordered_qty' => 'float', 'received_qty' => 'float'];

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'requisition_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function orderLines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'requisition_line_id');
    }

    /** Adds `ordered_qty` and `received_qty`. */
    public function scopeProgress(Builder $query): void
    {
        $query->select('purchase_requisition_lines.*')->selectRaw(self::ORDERED.' as ordered_qty')->selectRaw(self::RECEIVED.' as received_qty');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereRaw('purchase_requisition_lines.qty - '.self::ORDERED.' > 0.004');
    }

    public function scopeComing(Builder $query): void
    {
        $query->whereRaw(self::ORDERED.' - '.self::RECEIVED.' > 0.004');
    }

    public function toOrder(): float
    {
        return max(0.0, round((float) $this->qty - $this->ordered_qty, 2));
    }
}
