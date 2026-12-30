<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Technician extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'employee_id', 'branch_id', 'name', 'skill_level', 'specialisations', 'cost_rate', 'is_active', 'user_id',
    ];

    protected $hidden = ['pin'];

    protected $casts = [
        'cost_rate' => 'decimal:2',
        'is_active' => 'boolean',
        'pin_locked_until' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
