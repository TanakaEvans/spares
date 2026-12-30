<?php

namespace App\Services;

use App\Models\Role;
use App\Models\SystemRoute;
use App\Models\User;
use Illuminate\Support\Collection;

/** The yes/no list of what a role can do (config/permissions.php) over the permission keys. */
class PermissionList
{
    private ?Collection $keys = null;

    /**
     * Every line with whether this role has it: 'yes', 'no' or 'part', and
     * whether the person looking may give it (nobody gives what they do not have).
     *
     * @return list<array{group:string,lines:list<array{id:string,label:string,has:string,may:bool}>}>
     */
    public function for(?Role $role, User $viewer): array
    {
        $has = $role ? $role->systemRoutes()->pluck('name')->flip() : collect();
        $all = $role?->isSuperuser() ?? false;
        $mine = $this->of($viewer);
        $out = [];
        foreach (config('permissions.groups') as $group => $lines) {
            $rows = [];
            foreach ($lines as $i => [$label, $patterns]) {
                $names = $this->match($patterns);
                if ($names->isEmpty()) {
                    continue;
                }
                $count = $all ? $names->count() : $names->filter(fn ($n) => $has->has($n))->count();
                $rows[] = ['id' => "{$group}.{$i}", 'label' => $label, 'has' => $count === 0 ? 'no' : ($count === $names->count() ? 'yes' : 'part'),
                    'may' => $mine === null || $names->every(fn ($n) => $mine->has($n))];
            }
            $out[] = ['group' => $group, 'lines' => $rows];
        }

        return $out;
    }

    /**
     * Save the answers that changed. Lines left alone keep exactly what they had.
     *
     * @param  array<string, bool>  $answers  line id => yes or no
     */
    public function save(Role $role, array $answers, User $by): void
    {
        $now = collect($this->for($role, $by))->flatMap(fn ($g) => $g['lines'])->keyBy('id');
        $give = $take = collect();
        foreach ($answers as $id => $yes) {
            $line = $now->get($id);
            if (! $line || $line['has'] === ($yes ? 'yes' : 'no')) {
                continue;
            }
            abort_unless($line['may'], 403, 'You cannot give or take away what you may not do yourself.');
            [$group, $i] = [substr($id, 0, strrpos($id, '.')), (int) substr($id, strrpos($id, '.') + 1)];
            $names = $this->match(config('permissions.groups')[$group][$i][1]);
            $yes ? $give = $give->merge($names) : $take = $take->merge($names);
        }
        // A key that another "yes" line also needs stays.
        $role->systemRoutes()->detach($this->ids($take->diff($give)->diff($this->keptBy($now, $answers))));
        $role->systemRoutes()->syncWithoutDetaching($this->ids($give));
    }

    /** May this person hand out this role? Only when it holds nothing they lack. */
    public function mayGive(User $giver, Role $role): bool
    {
        $mine = $this->of($giver);

        return $mine === null || (! $role->isSuperuser() && $role->systemRoutes()->pluck('name')->every(fn ($n) => $mine->has($n)));
    }

    public function match(array $patterns): Collection
    {
        $this->keys ??= SystemRoute::pluck('id', 'name');

        return $this->keys->keys()->filter(fn (string $n) => collect($patterns)->contains(fn ($p) => fnmatch($p, $n)))->values();
    }

    private function keptBy(Collection $now, array $answers): Collection
    {
        return $now->filter(fn ($l) => $l['has'] === 'yes' && ($answers[$l['id']] ?? true))->keys()
            ->flatMap(function (string $id) {
                $dot = strrpos($id, '.');

                return $this->match(config('permissions.groups')[substr($id, 0, $dot)][(int) substr($id, $dot + 1)][1]);
            });
    }

    private function ids(Collection $names): array
    {
        return $names->unique()->map(fn ($n) => $this->keys[$n])->values()->all();
    }

    /** null = everything */
    private function of(User $user): ?Collection
    {
        return $user->hasRole('Superuser') ? null : collect($user->getAccessibleRoutes())->flip();
    }
}
