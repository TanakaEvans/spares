<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo or a few words about the car: at check-in, during the work or when it is done. */
class JobCardNote extends Model
{
    protected $fillable = ['job_card_id', 'technician_id', 'user_id', 'stage', 'is_finding', 'text', 'photo_path', 'handled_at'];

    protected $casts = ['is_finding' => 'boolean', 'handled_at' => 'datetime'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function forPage(): array
    {
        return ['id' => $this->id, 'stage' => $this->stage, 'finding' => $this->is_finding, 'text' => $this->text, 'open' => $this->is_finding && $this->handled_at === null,
            'photo' => $this->photo_path ? route('workshop.notes.photo', $this) : null, 'by' => $this->technician?->name ?? $this->user?->name, 'by_id' => $this->technician_id, 'at' => $this->created_at->toIso8601String()];
    }
}
