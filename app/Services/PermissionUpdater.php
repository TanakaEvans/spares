<?php

namespace App\Services;

use App\Models\Role;
use App\Models\SystemRoute;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemRouteSeeder;

/** New screens after an update: their permissions, and which roles get them. */
class PermissionUpdater
{
    /**
     * Only keys that are new get their default roles; what the owner took away stays away.
     *
     * @return int how many keys were new
     */
    public function addNew(): int
    {
        $known = SystemRoute::pluck('name')->all();
        (new SystemRouteSeeder)->run();
        $new = SystemRoute::whereNotIn('name', $known)->pluck('id', 'name');
        if ($new->isEmpty()) {
            return 0;
        }
        (new RolePermissionSeeder)->grant($new);

        // Two roles came with real branches (Phase 12). Added once: a shop that removes them keeps it so.
        if ($new->has('branch.all')) {
            foreach (['Branch manager' => 'Runs the branches where they work, and sees only those', 'Mechanic' => 'Works on job cards: hours, parts and progress'] as $name => $about) {
                if (! Role::where('name', $name)->exists()) {
                    $role = Role::create(['name' => $name, 'description' => $about]);
                    $role->systemRoutes()->sync(RolePermissionSeeder::expand(RolePermissionSeeder::DEFAULTS[$name], SystemRoute::pluck('id', 'name')));
                }
            }
        }

        // The same for the tablet in the workshop (Phase 16).
        if ($new->has('workshop.my-jobs.index') && ! Role::where('name', 'Workshop tablet')->exists()) {
            $role = Role::create(['name' => 'Workshop tablet', 'description' => 'One tablet in the workshop for all mechanics: opens only My jobs']);
            $role->systemRoutes()->sync(RolePermissionSeeder::expand(RolePermissionSeeder::DEFAULTS['Workshop tablet'], SystemRoute::pluck('id', 'name')));
        }

        // Who saw the list of requisitions before still sees everybody's (Phase 27).
        if ($new->has('purchasing.requisitions.all')) {
            Role::whereHas('systemRoutes', fn ($q) => $q->where('name', 'purchasing.requisitions.index'))->whereHas('systemRoutes', fn ($q) => $q->where('name', 'purchasing.overview'))->get()
                ->each(fn (Role $r) => $r->systemRoutes()->syncWithoutDetaching([$new['purchasing.requisitions.all'], ...$new->only(['purchasing.requisitions.show', 'purchasing.requisitions.print'])->values()]));
            // The list itself is older than asking: who may ask now can open it.
            $list = SystemRoute::where('name', 'purchasing.requisitions.index')->value('id');
            Role::whereHas('systemRoutes', fn ($q) => $q->where('name', 'purchasing.requisitions.create'))->get()->each(fn (Role $r) => $r->systemRoutes()->syncWithoutDetaching([$list]));
        }

        // And for the accountant outside (Phase 17).
        if ($new->has('finance.accountant.index') && ! Role::where('name', 'Outside accountant')->exists()) {
            $role = Role::create(['name' => 'Outside accountant', 'description' => 'An accountant outside the business: sees the books and downloads them, changes nothing']);
            $role->systemRoutes()->sync(RolePermissionSeeder::expand(RolePermissionSeeder::DEFAULTS['Outside accountant'], SystemRoute::pluck('id', 'name')));
        }

        return $new->count();
    }
}
