<?php

namespace App\Models\Concerns;

use App\Models\Alert;
use App\Models\ApprovalRequest;
use App\Models\GlJournal;
use App\Models\SerialNumber;
use App\Models\Technician;
use App\Models\WorkshopFollowUp;
use App\Services\BranchContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * A document of one branch. Lists use `Model::seen()`; opening one by its
 * address is checked by EnsureBranchAccess. Services that keep the books never
 * use `seen()`: balances and checks are always for the whole business.
 */
trait BelongsToBranch
{
    /** May a row have no branch, and so be of the whole business? */
    protected function ofWholeBusiness(): bool
    {
        return in_array(static::class, [Alert::class, ApprovalRequest::class, GlJournal::class, SerialNumber::class, Technician::class, WorkshopFollowUp::class], true);
    }

    /** @return list<int> branches this document belongs to; empty = the whole business */
    public function branchIds(): array
    {
        return array_values(array_filter([(int) $this->branch_id]));
    }

    public function scopeSeen(Builder $query): void
    {
        if ($branch = app(BranchContext::class)->seen()) {
            $this->limitToBranch($query, $branch);
        }
    }

    /** Everything this person may open, whichever branch is on the screen now. */
    public function scopeReachable(Builder $query): void
    {
        $mine = app(BranchContext::class)->reachable();
        if ($mine !== null) {
            $query->where(fn (Builder $q) => $this->limitToBranch($q, $mine));
        }
    }

    protected function limitToBranch(Builder $query, int|array $branch): void
    {
        $column = $query->qualifyColumn('branch_id');
        // "Or no branch" costs the database its index: ask it only where a row can be of the whole business.
        $this->ofWholeBusiness() ? $query->where(fn ($q) => $q->whereIn($column, (array) $branch)->orWhereNull($column)) : $query->whereIn($column, (array) $branch);
    }
}
