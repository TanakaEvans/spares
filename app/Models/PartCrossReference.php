<?php

namespace App\Models;

use App\Services\PartWords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartCrossReference extends Model
{
    protected $fillable = ['part_id', 'reference_number', 'brand_id', 'type', 'notes'];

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

    public function brand(): BelongsTo
    {
        return $this->belongsTo(PartBrand::class, 'brand_id');
    }
}
