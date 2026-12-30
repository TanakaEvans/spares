<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person with one drawer, from the first count to the last. Written only by TillShiftService. */
class TillShift extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'user_id', 'opened_at', 'closed_at', 'closed_by', 'left_in_drawer', 'note'];

    protected $casts = ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'left_in_drawer' => 'decimal:2'];

    public function counts(): HasMany
    {
        return $this->hasMany(TillShiftCount::class);
    }

    public function drops(): HasMany
    {
        return $this->hasMany(TillDrop::class);
    }

    public function journals(): HasMany
    {
        return $this->hasMany(GlJournal::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** For the list of unfinished work. */
    public function getWordsAttribute(): string
    {
        return "Shift of {$this->user?->name}";
    }
}
