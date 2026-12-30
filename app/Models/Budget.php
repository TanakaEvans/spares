<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What we plan to earn and spend in one financial year; several versions, one in use (7.14). */
class Budget extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'starts_on', 'in_use', 'created_by'];

    protected $casts = ['starts_on' => 'date', 'in_use' => 'boolean'];

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }
}
