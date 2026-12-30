<?php

namespace App\Models;

use App\Models\Concerns\FitsVehicle;
use App\Services\PartWords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartFitment extends Model
{
    use FitsVehicle;

    protected $fillable = [
        'part_id', 'make_id', 'model_id', 'variant_id', 'year_from', 'year_to',
        'engine_code', 'notes', 'source', 'confirmed',
    ];

    protected $casts = ['confirmed' => 'boolean'];

    protected static function booted(): void
    {
        $found = fn (self $f) => PartWords::keep([(int) $f->part_id]); // the car and the engine find the part
        static::saved($found);
        static::deleted($found);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
