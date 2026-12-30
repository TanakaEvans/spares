<?php

namespace App\Services;

use App\Http\Middleware\EnforceRoutePermission;
use App\Models\CustomerVehicle;
use App\Models\Part;
use App\Models\User;
use App\Support\LicenceDisc;
use Illuminate\Support\Facades\Route as RouteFacade;

class GlobalSearchService
{
    public function __construct(private readonly FeatureService $features, private readonly BranchContext $branches) {}

    /**
     * Grouped palette results. Prefix operators scope the search:
     *   > pages/actions only · u: users only
     *   p: parts · v: cars of customers (number plate, VIN, engine number)
     *   (c:/d: are reserved for customers/documents.)
     */
    public function search(string $query, User $user): array
    {
        $query = trim($query);
        $scope = null;

        foreach (['>' => 'pages', 'u:' => 'users', 'p:' => 'parts', 'c:' => 'customers', 'd:' => 'documents', 'v:' => 'vehicles'] as $prefix => $name) {
            if (str_starts_with($query, $prefix)) {
                $scope = $name;
                $query = trim(substr($query, strlen($prefix)));
                break;
            }
        }

        $groups = [];

        if ($scope === null || $scope === 'parts') {
            $parts = $this->searchParts($query);
            if ($parts !== []) {
                $groups[] = ['group' => 'Parts', 'items' => $parts];
            }
        }

        if (($scope === null || $scope === 'vehicles') && ($cars = $this->searchCars($query, $user)) !== []) {
            $groups[] = ['group' => 'Cars', 'items' => $cars];
        }

        if ($scope === null || $scope === 'pages') {
            $pages = $this->searchPages($query, $user);
            if ($pages !== []) {
                $groups[] = ['group' => 'Pages', 'items' => $pages];
            }
        }

        if (($scope === null || $scope === 'users') && $user->hasRole('Superuser')) {
            $users = $this->searchUsers($query);
            if ($users !== []) {
                $groups[] = ['group' => 'Users', 'items' => $users];
            }
        }

        return $groups;
    }

    private function searchParts(string $query): array
    {
        if (mb_strlen($query) < 2) {
            return [];
        }

        return Part::search($query)
            ->with('stockLevels')
            ->limit(6)
            ->get()
            ->map(fn (Part $p) => [
                'type' => 'part',
                'label' => "{$p->part_number} — {$p->description}",
                'icon' => 'package',
                'url' => route('inventory.parts.show', $p->id),
                'hint' => ($avail = (float) $p->stockLevels->sum(
                    fn ($l) => (float) $l->qty_on_hand - (float) $l->qty_reserved
                )) > 0 ? "{$avail} in stock" : 'out of stock',
            ])
            ->all();
    }

    /** Cars of our customers, for who may open them. */
    private function searchCars(string $query, User $user): array
    {
        $number = LicenceDisc::plain($query);
        $page = 'workshop.vehicles.show';
        if (strlen($number) < 3 || ! $user->hasRouteAccess($page) || ! $this->features->routeOpen($page, $this->branches->forFeatures())) {
            return [];
        }

        return CustomerVehicle::with('make:id,name', 'model:id,name', 'customer:id,name')->where('is_active', true)
            ->where(function ($q) use ($number) {
                foreach (['registration', 'vin', 'engine_code'] as $column) {
                    $q->orWhereRaw("REPLACE(REPLACE(UPPER({$column}), ' ', ''), '-', '') LIKE ?", ["%{$number}%"]);
                }
            })->latest('id')->limit(6)->get()
            ->map(fn (CustomerVehicle $c) => ['type' => 'vehicle', 'label' => $c->label(), 'icon' => 'car', 'url' => route($page, $c->id), 'hint' => $c->customer?->name])
            ->all();
    }

    private function searchPages(string $query, User $user): array
    {
        if ($query === '') {
            return [];
        }

        $needle = mb_strtolower($query);

        return collect(config('search_pages', []))
            ->filter(fn ($page) => RouteFacade::has($page['route']))
            ->filter(fn ($page) => str_contains(mb_strtolower($page['label'].' '.($page['keywords'] ?? '')), $needle))
            ->filter(fn ($page) => EnforceRoutePermission::isExempt($page['route']) || $user->hasRouteAccess($page['route']))
            ->filter(fn ($page) => $this->features->routeOpen($page['route'], $this->branches->forFeatures()))
            ->take(6)
            ->map(fn ($page) => [
                'type' => 'page',
                'label' => $page['label'],
                'icon' => $page['icon'] ?? 'file',
                'url' => route($page['route'], $page['params'] ?? []),
                'hint' => null,
            ])
            ->values()
            ->all();
    }

    private function searchUsers(string $query): array
    {
        if (mb_strlen($query) < 2) {
            return [];
        }

        return User::where(fn ($q) => $q
            ->where('name', 'like', "%{$query}%")
            ->orWhere('username', 'like', "%{$query}%")
            ->orWhere('email', 'like', "%{$query}%"))
            ->limit(4)
            ->get()
            ->map(fn (User $u) => [
                'type' => 'user',
                'label' => $u->name,
                'icon' => 'user',
                'url' => route('auth.users.show', $u->id),
                'hint' => $u->status === 'active' ? $u->username : "{$u->username} · inactive",
            ])
            ->all();
    }
}
