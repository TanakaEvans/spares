<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Which company a branch belongs to, and which branches a company has. What has no company or no branch is of
 * the first company, so a shop with one company needs nothing (docs/modules/10-system-administration/10.14-companies.md).
 */
class Companies
{
    /** The number under which a list of branches also means "without a branch". */
    public const NO_BRANCH = 0;

    /*
     * Only a company added under My business › Companies has a short code, and only those stand beside the first.
     * Any other record in the table (left by an old set-up) is the first one: its branches never lose their books.
     */

    public function first(): ?Company
    {
        return Company::orderBy('id')->first();
    }

    public function isFirst(?int $company): bool
    {
        return $company === null || ! Company::whereKey($company)->whereNotNull('short_code')->exists();
    }

    /** More than one company at work? */
    public function many(): bool
    {
        return Company::whereNotNull('short_code')->exists();
    }

    /** @return Collection<int, Company> */
    public function all(): Collection
    {
        return Company::orderBy('id')->get()->filter(fn (Company $c, int $i) => $i === 0 || $c->short_code !== null)->values();
    }

    public function of(Branch|int|null $branch): ?Company
    {
        $branch = is_int($branch) ? Branch::find($branch) : $branch;

        return $this->isFirst($branch?->company_id) ? $this->first() : Company::find($branch->company_id);
    }

    public function idOf(Branch|int|null $branch): ?int
    {
        return $this->of($branch)?->id;
    }

    /**
     * Its branches, closed ones too, for services that take one branch or several. The first company also has
     * what was written without a branch.
     *
     * @return list<int>
     */
    public function branches(int $company): array
    {
        $first = $this->isFirst($company);
        $others = Company::whereNotNull('short_code')->select('id');
        $ids = Branch::when($first, fn ($q) => $q->where(fn ($x) => $x->whereNull('company_id')->orWhereNotIn('company_id', $others)), fn ($q) => $q->where('company_id', $company))->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();

        return $first ? [self::NO_BRANCH, ...$ids] : ($ids ?: [-1]);
    }

    /** The books are looked at for one company: that of the branch, or branches, on the screen. */
    public function onScreen(): ?Company
    {
        return Company::find(app(BranchContext::class)->company()) ?? $this->of(app(BranchContext::class)->currentOrNull());
    }

    /** @return list<int>|null null: there is one company, so every branch */
    public function branchesOnScreen(): ?array
    {
        return $this->many() ? $this->branches($this->onScreen()->id) : null;
    }

    /**
     * All branches of the company, or companies, that these branches are of: a bank account serves its whole company.
     *
     * @return list<int>|null null: everything
     */
    public function around(int|array|null $branch): ?array
    {
        $companies = $this->idsAround($branch);

        return $companies === null ? null : collect($companies)->flatMap(fn (int $c) => $this->branches($c))->values()->all();
    }

    /** @return list<int>|null the companies of these branches; null: everything */
    public function idsAround(int|array|null $branch): ?array
    {
        if ($branch === null || ! $this->many()) {
            return null;
        }
        $first = in_array(self::NO_BRANCH, (array) $branch, true) ? [$this->first()->id] : [];

        $mine = $this->all()->pluck('id');

        return Branch::whereIn('id', (array) $branch)->pluck('company_id')->map(fn ($c) => $mine->contains($c) ? (int) $c : $this->first()->id)->merge($first)->unique()->values()->all();
    }

    /** More than one company at once: then what they sold each other is not sales of the business. */
    public function together(int|array|null $branch): bool
    {
        return $this->many() && ($branch === null || count($this->idsAround($branch)) > 1);
    }

    /** Asks for these branches where a row may be without one (the first company has those). */
    public static function within(Builder|EloquentBuilder $query, string $column, int|array|null $branch): void
    {
        if ($branch === null) {
            return;
        }
        $query->where(fn ($q) => $q->whereIn($column, (array) $branch)->when(in_array(self::NO_BRANCH, (array) $branch, true), fn ($x) => $x->orWhereNull($column)));
    }

    public function sameCompany(int $a, int $b): bool
    {
        return $this->idOf($a) === $this->idOf($b);
    }
}
