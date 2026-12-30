<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\CarNumbers;
use App\Services\PartWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Part extends Model
{
    use Auditable;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'part_number', 'oem_number', 'description', 'short_description',
        'category_id', 'brand_id', 'unit_id', 'barcode_ean', 'barcode_code128',
        'weight_kg', 'is_oem', 'is_active', 'is_discontinued', 'notes',
        'sold_by_measure', 'deposit_amount', 'vat_type', 'hs_code',
    ];

    protected $casts = [
        'weight_kg' => 'decimal:3',
        'is_oem' => 'boolean',
        'is_active' => 'boolean',
        'is_discontinued' => 'boolean',
        'sold_by_measure' => 'boolean',
        'deposit_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $part) {
            if ($part->wasRecentlyCreated || $part->wasChanged(['part_number', 'oem_number', 'barcode_ean', 'barcode_code128', 'description', 'brand_id'])) {
                PartWords::keep([$part->id]);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PartCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(PartBrand::class, 'brand_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_id');
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /** How it is bought, when that is not how it is sold. */
    public function buyingUnits(): HasMany
    {
        return $this->hasMany(PartUnit::class);
    }

    public function crossReferences(): HasMany
    {
        return $this->hasMany(PartCrossReference::class);
    }

    public function approvedSuppliers(): HasMany
    {
        return $this->hasMany(ApprovedSupplier::class);
    }

    public function fitments(): HasMany
    {
        return $this->hasMany(PartFitment::class);
    }

    /** The active supersession pointing AWAY from this (old) part. */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(PartSupersession::class, 'old_part_id')->where('is_active', true);
    }

    public function supersedes(): HasMany
    {
        return $this->hasMany(PartSupersession::class, 'new_part_id')->where('is_active', true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * The one part search (ui-rules §6): part number, OEM number, barcodes,
     * description, cross-reference numbers, brand, and the cars and engines it
     * fits. Every word must match somewhere, in any order — "control arm i10"
     * finds "CONTROL ARM - HYU I10 09- LH". A VIN, number plate or engine
     * number is read as the car it stands for (CarNumbers).
     *
     * @param  bool  $ourCars  false for people from outside: a plate must not tell them about somebody's car
     */
    public function scopeSearch(Builder $query, string $term, bool $ourCars = true): Builder
    {
        return self::narrow($query, app(CarNumbers::class)->read($term, $ourCars));
    }

    /**
     * Only the parts that CarNumbers::read() asks for.
     *
     * @param  string|null  $key  the column with the id of the part, when the query is about something else
     */
    public static function narrow(Builder $query, array $read, ?string $key = null): Builder
    {
        if ($read['fits']) {
            $car = $read['fits'];
            $fits = PartFitment::forVehicle($car['make'], $car['model'], $car['variant'], $car['year']);
            // A part of which we know only the make is not shown as one for this car, unless it names the model.
            if ($car['model']) {
                $name = VehicleModel::whereKey($car['model'])->value('name');
                $fits->where(fn (Builder $q) => $q->where('model_id', $car['model'])->orWhereIn('part_id', PartWords::find(self::query(), [[$name => true]])->select('id')));
            }
            $query->whereIn($key ?? $query->qualifyColumn('id'), $fits->select('part_id'));
        }
        if ($engines = $read['engines'] ?? []) {
            // "1KD" is also the end of the number of some bearing: the engine must be in the words or in the cars.
            $of = $query->getModel() instanceof self ? $query->qualifyColumn('description') : 'parts.description';
            $query->where(function (Builder $q) use ($engines, $of, $query, $key) {
                foreach ($engines as $engine) {
                    $q->orWhere($of, 'like', "%{$engine}%");
                }
                $q->orWhereIn($key ?? $query->qualifyColumn('id'), PartFitment::whereIn('engine_code', $engines)->select('part_id'));
            });
        }

        return $read['fits'] && $read['asked'] === [] ? $query : PartWords::find($query, $read['asked'], $key);
    }

    /** @return list<array<string, bool>> each word of a search, with what may stand for it */
    public static function wordsOf(string $term): array
    {
        return array_map(self::searchVariants(...), self::split($term));
    }

    private static function split(string $term): array
    {
        return array_slice(preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY), 0, 6) ?: [''];
    }

    /**
     * The word, its singular, and the words that mean the same
     * (config/search_synonyms.php).
     *
     * @return array<string, bool> word => must match as a whole word
     */
    private static function searchVariants(string $word): array
    {
        $variants = [$word => false];
        $lower = mb_strtolower($word);
        $singular = preg_match('/^[a-z]{2,}[^s]s$/', $lower) ? substr($lower, 0, -1) : $lower;
        if ($singular !== $lower) {
            $variants[$singular] = false;
        }

        foreach (config('search_synonyms', []) as $group) {
            if (array_intersect([$lower, $singular], $group)) {
                foreach ($group as $other) {
                    $variants[$other] ??= mb_strlen($other) <= 3;
                }
            }
        }

        return $variants;
    }

    /**
     * Follow the supersession chain to the current part (A → B → C returns C).
     * Guards against accidental cycles.
     */
    public function resolveCurrent(int $maxHops = 5): self
    {
        $part = $this;
        $seen = [$part->id];

        while ($maxHops-- > 0 && ($link = $part->supersededBy()->with('newPart')->first())) {
            $next = $link->newPart;
            if ($next === null || in_array($next->id, $seen, true)) {
                break;
            }
            $part = $next;
            $seen[] = $part->id;
        }

        return $part;
    }
}
