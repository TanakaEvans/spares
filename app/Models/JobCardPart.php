<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardPart extends Model
{
    protected $fillable = [
        'job_card_id', 'part_id', 'description', 'qty', 'unit_price', 'unit_cost',
        'status', 'is_warranty', 'issued_by', 'issued_at',
        'kit_id', 'kit_ref', 'kit_name', 'kit_swapped', 'amount_excl', 'amount_vat',
        'qty_kept', 'asked_by', 'wanted_at', 'arrived_at', 'transfer_id', 'estimate_id', 'approved',
    ];

    protected static function booted(): void
    {
        static::updated(function (self $p) {
            $say = ['issued' => 'taken from stock', 'returned' => 'put back in stock', 'wanted' => 'must be ordered', 'arrived' => 'came in and is kept aside'][$p->status] ?? null;
            if ($say && $p->wasChanged('status')) {
                JobCardEvent::note($p->job_card_id, 'parts', (float) $p->qty." × {$p->description} {$say}");
            }
        });
    }

    /** Asked for, on order, or here and kept aside: not in the mechanic's hands yet. */
    public const WAITING = ['requested', 'wanted', 'arrived'];

    protected $casts = [
        'qty' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'is_warranty' => 'boolean',
        'kit_swapped' => 'boolean',
        'amount_excl' => 'decimal:2',
        'amount_vat' => 'decimal:2',
        'issued_at' => 'datetime',
        'approved' => 'boolean',
        'qty_kept' => 'decimal:2',
        'wanted_at' => 'datetime',
        'arrived_at' => 'datetime',
    ];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    /** Another branch sends it. */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'transfer_id');
    }

    /** What the customer is charged for it before VAT. */
    public function charged(): float
    {
        return $this->amount_excl !== null ? (float) $this->amount_excl : round((float) $this->qty * (float) $this->unit_price, 2);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
