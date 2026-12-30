<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarrantyClaim extends Model
{
    use BelongsToBranch;

    public function branchIds(): array
    {
        return array_values(array_filter([(int) $this->jobCard?->branch_id]));
    }

    protected function limitToBranch(Builder $query, int|array $branch): void
    {
        $query->where(fn ($q) => $q->whereNull($query->qualifyColumn('job_card_id'))->orWhereHas('jobCard', fn ($j) => $j->whereIn('branch_id', (array) $branch)));
    }

    protected $fillable = ['claim_number', 'job_card_id', 'job_card_part_id', 'supplier_id', 'part_id', 'status', 'fault', 'claim_amount', 'credit_amount', 'supplier_ref'];

    protected $casts = ['claim_amount' => 'decimal:2', 'credit_amount' => 'decimal:2'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
