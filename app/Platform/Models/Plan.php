<?php

namespace App\Platform\Models;

class Plan extends PlatformModel
{
    protected $table = 'plans';

    protected $casts = ['public' => 'boolean', 'active' => 'boolean'];

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PlanVersion::class)->orderByDesc('version');
    }

    /** What a new customer gets. */
    public function current(): ?PlanVersion
    {
        return $this->versions()->first();
    }
}
