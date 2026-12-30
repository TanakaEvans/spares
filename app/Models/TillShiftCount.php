<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The notes of one currency in the drawer of a shift. */
class TillShiftCount extends Model
{
    protected $fillable = ['till_shift_id', 'gl_account_id', 'opened', 'expected', 'counted', 'over'];

    protected $casts = ['opened' => 'decimal:2', 'expected' => 'decimal:2', 'counted' => 'decimal:2', 'over' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(TillShift::class, 'till_shift_id');
    }
}
