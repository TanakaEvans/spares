<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** From coming to work until going home. */
class TechnicianDay extends Model
{
    protected $fillable = ['technician_id', 'started_at', 'ended_at', 'guessed'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime', 'guessed' => 'boolean'];

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
