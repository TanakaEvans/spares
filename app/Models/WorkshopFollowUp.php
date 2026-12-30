<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkshopFollowUp extends Model
{
    use BelongsToBranch;

    public const KINDS = ['service' => 'Service due', 'advised' => 'Work we advised', 'how' => 'How was it?', 'licence' => 'Licence disc'];

    protected $fillable = ['kind', 'vehicle_id', 'customer_id', 'job_card_id', 'branch_id', 'channel', 'answer', 'note', 'user_id'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(CustomerVehicle::class, 'vehicle_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
