<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Notes that went from the drawer to the safe during a shift. */
class TillDrop extends Model
{
    protected $fillable = ['till_shift_id', 'gl_account_id', 'amount', 'note', 'created_by'];

    protected $casts = ['amount' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(TillShift::class, 'till_shift_id');
    }
}
