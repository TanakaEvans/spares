<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something that is wrong with the car. It becomes work on the quotation, work for later, or nothing. */
class JobFinding extends Model
{
    protected $fillable = ['job_card_id', 'job_inspection_id', 'item', 'description', 'urgency', 'state', 'user_id'];

    /** @return array<string, string> the same words as work that is advised for later */
    public static function urgencies(): array
    {
        return VehicleAdvisedWork::PRIORITIES;
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(JobInspection::class, 'job_inspection_id');
    }
}
