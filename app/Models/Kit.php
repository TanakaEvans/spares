<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A named list of parts (and work) sold together. It has no stock of its own. */
class Kit extends Model
{
    use Auditable, SoftDeletes;

    public const KINDS = ['service' => 'Service', 'repair' => 'Repair', 'bundle' => 'Bundle'];

    public const PRICING = ['add_up' => 'Add up the parts', 'less_pct' => 'Parts less a percentage', 'one_price' => 'One kit price'];

    public const LEVELS = ['good' => 'Good', 'better' => 'Better', 'best' => 'Best'];

    protected $fillable = [
        'code', 'name', 'kind', 'branch_id', 'pricing', 'less_pct', 'has_levels', 'price_good', 'price_better', 'price_best',
        'service_km', 'service_months', 'box_part_id', 'notes', 'is_active',
    ];

    protected $casts = [
        'less_pct' => 'decimal:2', 'has_levels' => 'boolean', 'is_active' => 'boolean',
        'price_good' => 'decimal:2', 'price_better' => 'decimal:2', 'price_best' => 'decimal:2',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(KitLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function fitments(): HasMany
    {
        return $this->hasMany(KitFitment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function box(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'box_part_id');
    }

    /** Kits this branch sells: its own and those for every branch. */
    public function scopeAt(Builder $query, int $branchId): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId));
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        foreach (array_slice(preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $word).'%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like)
                ->orWhereHas('fitments.make', fn ($m) => $m->where('name', 'like', $like))
                ->orWhereHas('fitments.model', fn ($m) => $m->where('name', 'like', $like)));
        }

        return $query;
    }

    /** The name on a document: "Hilux minor service (Better)". */
    public function called(string $level): string
    {
        return $this->has_levels ? "{$this->name} (".self::LEVELS[$level].')' : $this->name;
    }
}
