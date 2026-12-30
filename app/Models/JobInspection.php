<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One inspection of the car of a job. The questions are copied from the template, so an old one never changes. */
class JobInspection extends Model
{
    public const ANSWERS = ['good' => 'Good', 'soon' => 'Needs attention soon', 'bad' => 'Must be repaired', 'not_here' => 'Not on this car'];

    protected $fillable = ['job_card_id', 'inspection_template_id', 'name', 'technician_id', 'answers', 'summary', 'finished_at', 'user_id'];

    protected $casts = ['answers' => 'array', 'finished_at' => 'datetime'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(JobFinding::class);
    }
}
