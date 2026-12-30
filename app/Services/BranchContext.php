<?php

namespace App\Services;

use App\Http\Middleware\EnforceRoutePermission;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * The one answer to "which branch now?" (docs/product/12 §12.2).
 *
 *  current()  where new work is recorded: always one branch
 *  seen()     what lists and reports show: one branch, several (a whole company), or null for all of them
 *  reachable() which branches' documents this person may open at all
 */
class BranchContext
{
    private const PERMISSION = 'branch.all';

    private const EVERY_COMPANY = 'company.all';

    /** @var array<int, bool> */
    private array $all = [];

    /** @var array<int, bool> */
    private array $wide = [];

    private ?Collection $active = null;

    private ?bool $many = null;

    private ?Request $for = null;

    public function current(): Branch
    {
        $mine = $this->mine();
        $chosen = $this->session('branch.current');

        return $mine->firstWhere('id', $chosen) ?? $this->home($mine) ?? $this->main();
    }

    public function currentOrNull(): ?Branch
    {
        return Branch::exists() ? $this->current() : null;
    }

    /**
     * The branch whose documents are shown now; a list = all branches of a company; null = everything together.
     *
     * @return int|list<int>|null
     */
    public function seen(?Request $request = null): int|array|null
    {
        if (! Auth::user() || $this->active()->count() < 2) {
            return null;
        }
        $request ??= request();
        if ($asked = $request->integer('branch_id')) {
            return $asked; // checked by EnsureBranchAccess
        }

        if ($company = $this->wholeCompany()) {
            return app(Companies::class)->branches($company);
        }
        if ($this->showsAll() || ($request->query('branch_id') === 'all' && $this->mayTogether())) {
            return $this->mayAll() ? null : $this->ofMyCompanies();
        }

        return $this->current()->id;
    }

    public function showsAll(): bool
    {
        return $this->mayTogether() && (bool) $this->session('branch.all');
    }

    /** The company that was chosen as a whole at the top of the screen. */
    private function wholeCompany(): ?int
    {
        $chosen = (int) $this->session('branch.company');

        return $chosen && $this->mayTogether() && $this->myCompanies()->contains($chosen) ? $chosen : null;
    }

    /** The company on the screen. Books are kept for one at a time. */
    public function company(): ?int
    {
        return $this->many() ? $this->wholeCompany() ?? app(Companies::class)->idOf($this->current()) : app(Companies::class)->first()?->id;
    }

    /** See more than one branch on a screen: every branch of the companies where this person works. */
    public function mayTogether(?User $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user) {
            return true;
        }
        $this->fresh();

        return $this->wide[$user->id] ??= $this->has($user, self::PERMISSION);
    }

    private function has(User $user, string $permission): bool
    {
        return $user->hasRole('Superuser') || ! EnforceRoutePermission::enforcementActive() || $user->hasRouteAccess($permission);
    }

    private function many(): bool
    {
        $this->fresh();

        return $this->many ??= app(Companies::class)->many();
    }

    /** @return Collection<int, int> */
    public function myCompanies(?User $user = null): Collection
    {
        $user ??= Auth::user();
        $first = (int) app(Companies::class)->first()?->id;
        if (! $user || ($this->mayTogether($user) && $this->has($user, self::EVERY_COMPANY))) {
            return app(Companies::class)->all()->pluck('id');
        }
        $of = $user->branches()->get(['branches.id', 'branches.company_id'])->map(fn (Branch $b) => app(Companies::class)->idOf($b));

        return $of->isEmpty() ? collect([$first]) : $of->unique()->values();
    }

    /** @return list<int> */
    private function ofMyCompanies(?User $user = null): array
    {
        return $this->myCompanies($user)->flatMap(fn ($c) => app(Companies::class)->branches((int) $c))->values()->all();
    }

    /** May this person see and work in this branch? */
    public function reaches(User $user, ?int $branch): bool
    {
        return $branch === null || $this->mayAll($user) || ($this->mayTogether($user) && in_array($branch, $this->ofMyCompanies($user), true)) || $user->branches()->where('branches.id', $branch)->exists();
    }

    /** Everything, of every company. */
    public function mayAll(?User $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user) {
            return true; // the system itself: night work, commands
        }

        $this->fresh();

        return $this->all[$user->id] ??= $this->has($user, self::PERMISSION) && (! $this->many() || $this->has($user, self::EVERY_COMPANY));
    }

    /** @return list<int>|null null = every branch, closed ones too */
    public function reachable(): ?array
    {
        return $this->mayAll() ? null : ($this->mayTogether() ? $this->ofMyCompanies() : $this->mine()->pluck('id')->all());
    }

    /** @return list<int>|null branches where this person works or may work; null = every one */
    public function reachableBy(User $user): ?array
    {
        return $this->mayAll($user) ? null : ($this->mayTogether($user) ? $this->ofMyCompanies($user) : $user->branches()->pluck('branches.id')->all());
    }

    /** Branches to choose from, the current one first so forms start there. */
    public function choices(): Collection
    {
        if ($this->active()->isEmpty()) {
            return collect();
        }
        $current = $this->current()->id;

        return $this->mine()->sortBy(fn (Branch $b) => [$b->id === $current ? 0 : 1, $b->name])->values()->map->only('id', 'name');
    }

    /** For the feature switches: a branch may have its own. */
    public function forFeatures(): ?int
    {
        return Auth::user() && $this->active()->count() > 1 && ! $this->showsAll() && ! $this->wholeCompany() ? $this->current()->id : null;
    }

    public function choose(?int $branchId): void
    {
        if ($branchId === null) {
            abort_unless($this->mayTogether(), 403);
            session(['branch.all' => true, 'branch.company' => null]);

            return;
        }
        abort_unless($this->mine()->contains('id', $branchId), 403);
        session(['branch.all' => false, 'branch.company' => null, 'branch.current' => $branchId]);
    }

    /** All branches of one company. New work is saved at one of them. */
    public function chooseCompany(int $company): void
    {
        abort_unless($this->many() && $this->mayTogether() && $this->myCompanies()->contains($company), 403);
        $here = $this->current();
        $at = app(Companies::class)->idOf($here) === $company ? $here : $this->active()->first(fn (Branch $b) => app(Companies::class)->idOf($b) === $company);
        abort_unless($at !== null, 422, 'This company has no open branch yet.');
        session(['branch.all' => false, 'branch.company' => $company, 'branch.current' => $at->id]);
    }

    /** For the top bar; null when there is nothing to choose. */
    public function forScreen(): ?array
    {
        if ($this->active()->count() < 2) {
            return null;
        }
        $mine = $this->mine();

        return ['current' => $this->current()->only('id', 'name'), 'all' => $this->showsAll(), 'company' => $this->wholeCompany(), 'may_all' => $this->mayTogether(), 'companies' => $this->companiesForScreen($mine), 'list' => $mine->sortBy('name')->values()->map->only('id', 'name')];
    }

    /** @return list<array{id:int,name:string,branches:list<int>}> empty with one company */
    private function companiesForScreen(Collection $mine): array
    {
        return ! $this->many() ? [] : app(Companies::class)->all()->map(fn ($c) => ['id' => $c->id, 'name' => $c->trading_name ?: $c->name,
            'branches' => $mine->filter(fn (Branch $b) => app(Companies::class)->idOf($b) === $c->id)->pluck('id')->values()->all()])
            ->filter(fn ($c) => $c['branches'] !== [])->values()->all();
    }

    /** What was looked up is good for one request only. */
    private function fresh(): void
    {
        if ($this->for !== request()) {
            $this->for = request();
            $this->forget();
        }
    }

    public function forget(): void
    {
        $this->all = [];
        $this->wide = [];
        $this->active = null;
        $this->many = null;
    }

    /** @return Collection<int, Branch> */
    private function mine(): Collection
    {
        if ($this->mayAll() || $this->active()->isEmpty()) {
            return $this->active();
        }
        if ($this->mayTogether()) {
            return $this->active()->whereIn('id', $this->ofMyCompanies())->values();
        }
        $ids = Auth::user()->branches()->pluck('branches.id');

        return $ids->isEmpty() ? collect([$this->main()]) : $this->active()->whereIn('id', $ids)->values();
    }

    private function home(Collection $mine): ?Branch
    {
        $home = Auth::user()?->branches()->wherePivot('is_home', true)->value('branches.id');

        return $mine->firstWhere('id', $home) ?? $mine->firstWhere('is_main_branch', true) ?? $mine->first();
    }

    private function main(): Branch
    {
        return $this->active()->firstWhere('is_main_branch', true) ?? $this->active()->first() ?? Branch::orderByDesc('is_main_branch')->firstOrFail();
    }

    private function active(): Collection
    {
        $this->fresh();

        return $this->active ??= Branch::where('status', 'active')->orderBy('id')->get();
    }

    private function session(string $key): mixed
    {
        return request()->hasSession() ? request()->session()->get($key) : null;
    }
}
