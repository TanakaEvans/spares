<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Services\Companies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kept once for each company. Without a company it is of the first one. */
trait BelongsToCompany
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeOfCompany(Builder $query, ?int $company): void
    {
        app(Companies::class)->isFirst($company)
            ? $query->where(fn ($q) => $q->whereNull('company_id')->orWhereNotIn('company_id', Company::whereNotNull('short_code')->select('id')))
            : $query->where('company_id', $company);
    }
}
