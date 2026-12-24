<?php

namespace App\Models;

use App\Services\PartWords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovedSupplier extends Model
{
    protected $fillable = ['part_id', 'supplier_id', 'supplier_part_number', 'is_preferred', 'lead_time_days', 'notes'];

    protected $casts = ['is_preferred' => 'boolean'];

    protected static function booted(): void
    {
        $found = fn (self $r) => PartWords::keep([(int) $r->part_id]); // this number finds the part
        static::saved($found);
        static::deleted($found);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
