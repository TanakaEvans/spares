<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Rent, wages and the like. A reminder only: a person records that the money really left. */
class RepeatingBill extends Model
{
    use BelongsToBranch;

    protected $fillable = ['name', 'branch_id', 'gl_account_id', 'supplier_id', 'payee', 'usual_amount', 'day_of_month', 'next_due', 'is_active'];

    protected $casts = ['usual_amount' => 'decimal:2', 'next_due' => 'date', 'is_active' => 'boolean', 'day_of_month' => 'integer'];

    public function kind(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The same day one month later; the 31st becomes the last day of a short month. */
    public function dateAfter(Carbon $date): Carbon
    {
        $next = $date->copy()->startOfMonth()->addMonth();

        return $next->day(min($this->day_of_month, $next->daysInMonth));
    }

    public function moveOn(): void
    {
        $this->update(['next_due' => $this->dateAfter($this->next_due)]);
    }
}
