<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An entry in the books that comes back every month (7.14). */
class StandingEntry extends Model
{
    use BelongsToBranch;

    public const KINDS = ['same' => 'Every month the same', 'ahead' => 'Paid ahead', 'to_come' => 'Bill still to come'];

    protected $guarded = ['id'];

    protected $casts = ['lines' => 'array', 'first_month' => 'date', 'amount' => 'decimal:2', 'months' => 'integer', 'is_active' => 'boolean', 'branch_id' => 'integer', 'department_id' => 'integer'];

    public function runs(): HasMany
    {
        return $this->hasMany(StandingRun::class)->orderBy('month');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(GlJournal::class);
    }
}
