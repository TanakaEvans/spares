<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceRule extends Model
{
    use Auditable;

    protected static array $auditEvents = ['created', 'updated', 'deleted'];

    /** How the price ends that the customer sees. */
    public const ROUNDING = ['none' => 'As it comes', '95' => 'Ends in .95', '99' => 'Ends in .99', 'whole' => 'Whole amount'];

    protected $fillable = ['position', 'category_id', 'brand_id', 'customer_group_id', 'branch_id', 'cost_from', 'cost_to', 'markup_pct', 'min_markup_pct', 'rounding', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = [
        'cost_from' => 'decimal:2',
        'cost_to' => 'decimal:2',
        'markup_pct' => 'decimal:2',
        'min_markup_pct' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(PartCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(PartBrand::class, 'brand_id');
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
