<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesDocumentLine extends Model
{
    protected $fillable = [
        'document_id', 'part_id', 'line_type', 'labour_code', 'description', 'qty', 'unit_price',
        'discount_pct', 'vat_rate', 'vat_type', 'vat_amount', 'line_total_excl',
        'line_total_incl', 'unit_cost', 'qty_credited', 'source_line_id',
        'kit_id', 'kit_ref', 'kit_name', 'kit_swapped', 'qty_waiting', 'deposit_unit',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'discount_pct' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'line_total_excl' => 'decimal:2',
        'line_total_incl' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'qty_credited' => 'decimal:2',
        'kit_swapped' => 'boolean',
        'qty_waiting' => 'decimal:2',
        'deposit_unit' => 'decimal:2',
    ];

    /** What the next document of the same sale needs of this line: a kit's share stays to the cent. */
    public function carry(bool $newPrice = false): array
    {
        return $this->only('part_id', 'vat_type', 'description', 'kit_id', 'kit_ref', 'kit_name', 'kit_swapped') + [
            'qty' => (float) $this->qty, 'unit_price' => $newPrice ? null : (float) $this->unit_price, 'discount_pct' => (float) $this->discount_pct, 'deposit_unit' => (float) $this->deposit_unit,
        ] + ($this->kit_ref && ! $newPrice ? ['fixed' => ['excl' => (float) $this->line_total_excl, 'vat' => (float) $this->vat_amount, 'rate' => (float) $this->vat_rate,
            'discount' => max(0, round((float) $this->qty * (float) $this->unit_price * (float) $this->discount_pct / 100, 2))]] : []);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'document_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
