<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Services\LateJobs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A lift or a place to work on a car. */
class WorkshopBay extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'name', 'kind', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The cars that stand here now. */
    public function jobs(): HasMany
    {
        return $this->hasMany(JobCard::class, 'bay_id')->whereIn('status', LateJobs::BUSY);
    }
}
