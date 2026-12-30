<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlYear extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'start_date', 'end_date', 'status', 'result', 'figures', 'closed_by', 'closed_at'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'closed_at' => 'datetime', 'result' => 'decimal:2', 'figures' => 'array'];

    public function periods(): HasMany
    {
        return $this->hasMany(GlPeriod::class, 'year_id');
    }
}
