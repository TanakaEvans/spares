<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A person asks for parts to be bought. Only RequisitionService changes one. */
class PurchaseRequisition extends Model
{
    use Auditable;
    use BelongsToBranch;

    /** See the requisitions of everybody, not only your own. */
    public const ALL = 'purchasing.requisitions.all';

    protected static array $auditEvents = ['created', 'updated'];

    protected $guarded = ['id'];

    protected $casts = ['needed_by' => 'date', 'urgent' => 'boolean', 'estimated_total' => 'decimal:2', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'branch_id' => 'integer', 'requested_by' => 'integer'];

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

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionLine::class, 'requisition_id')->orderBy('id');
    }

    /** For the search of the list. */
    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(Part::class, 'purchase_requisition_lines', 'requisition_id', 'part_id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'declined'], true);
    }

    public static function seesAll(User $user): bool
    {
        return $user->mayUse(self::ALL);
    }

    /** What this person may see: everybody's, or what they asked themselves. Nobody sees what somebody else did not send yet. */
    public function scopeFor(Builder $query, User $user): void
    {
        self::seesAll($user) ? $query->where(fn ($q) => $q->where('status', '!=', 'draft')->orWhere('requested_by', $user->id)) : $query->where('requested_by', $user->id);
    }

    /** Approved, and something is still to be ordered. */
    public function scopeToOrder(Builder $query): void
    {
        $query->where('status', 'approved')->whereHas('lines', fn ($q) => $q->open());
    }

    /** Everything that is wanted has come in. */
    public function scopeDone(Builder $query): void
    {
        $query->where(fn ($q) => $q->where(fn ($x) => $x->where('status', 'approved')->whereDoesntHave('lines', fn ($l) => $l->open()))->orWhere('status', 'closed'))
            ->whereDoesntHave('lines', fn ($l) => $l->coming());
    }

    /** What the screens show. Needs `lines` loaded with progress(). */
    public function state(): string
    {
        if (! in_array($this->status, ['approved', 'closed'], true)) {
            return ['waiting' => 'waiting_approval', 'declined' => 'not_approved'][$this->status] ?? $this->status;
        }
        $open = $this->status === 'approved' && $this->lines->contains(fn (PurchaseRequisitionLine $l) => $l->toOrder() > 0);
        if ($open) {
            return $this->lines->contains(fn (PurchaseRequisitionLine $l) => $l->ordered_qty > 0) ? 'part_ordered' : 'approved';
        }

        return $this->lines->contains(fn (PurchaseRequisitionLine $l) => $l->ordered_qty > $l->received_qty + 0.004) ? 'ordered' : 'done';
    }
}
