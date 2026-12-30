<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Work above a rule that waits for somebody who may approve it (config/business_rules.php). */
class ApprovalRequest extends Model
{
    use BelongsToBranch;

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'amount' => 'decimal:2', 'decided_at' => 'datetime', 'steps' => 'array', 'step' => 'integer', 'step_since' => 'datetime', 'reminded_at' => 'datetime', 'branch_id' => 'integer', 'requested_by' => 'integer'];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ApprovalAnswer::class)->orderBy('id');
    }

    /** Who must answer now; null = anybody who may approve this kind. @return array{role_id:?int,user_id:?int,who:string}|null */
    public function currentStep(): ?array
    {
        return $this->steps[$this->step] ?? null;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
