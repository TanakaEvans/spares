<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One month of an entry that repeats, posted (7.14). */
class StandingRun extends Model
{
    protected $fillable = ['standing_entry_id', 'month', 'journal_id'];

    protected $casts = ['month' => 'date'];

    public function journal(): BelongsTo
    {
        return $this->belongsTo(GlJournal::class);
    }
}
