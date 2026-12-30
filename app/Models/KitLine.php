<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['kit_id', 'sort_order', 'type', 'part_id', 'category_id', 'find_words', 'labour_code_id', 'description', 'qty', 'may_swap'];

    protected $casts = ['qty' => 'decimal:2', 'may_swap' => 'boolean'];

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PartCategory::class, 'category_id');
    }

    public function labourCode(): BelongsTo
    {
        return $this->belongsTo(LabourCode::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(KitLineOption::class);
    }

    /** The part at this level; a level without its own part uses the one below it. */
    public function partAt(string $level): ?int
    {
        $better = $this->options->firstWhere('level', 'better')?->part_id;

        return match ($level) {
            'best' => $this->options->firstWhere('level', 'best')?->part_id ?? $better ?? $this->part_id,
            'better' => $better ?? $this->part_id,
            default => $this->part_id,
        };
    }
}
