<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Work we told the owner about and that was not done yet. */
class VehicleAdvisedWork extends Model
{
    public const PRIORITIES = ['safety' => 'Not safe to drive', 'soon' => 'Soon', 'next_service' => 'At the next service'];

    protected $table = 'vehicle_advised_work';

    protected $fillable = ['vehicle_id', 'job_card_id', 'description', 'priority', 'amount_incl', 'lines', 'status', 'done_job_id'];

    protected $casts = ['amount_incl' => 'decimal:2', 'lines' => 'array'];

    public function forPage(): array
    {
        return ['id' => $this->id, 'description' => $this->description, 'priority' => $this->priority, 'says' => self::PRIORITIES[$this->priority] ?? $this->priority, 'amount' => (float) $this->amount_incl,
            'date' => $this->created_at->toDateString(), 'job_id' => $this->job_card_id];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(CustomerVehicle::class, 'vehicle_id');
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }
}
