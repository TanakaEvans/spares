<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Everybody who can sign in: who they are, what they may do and where they work. */
class PeopleService
{
    public function __construct(
        private readonly PermissionList $permissions,
        private readonly BranchContext $branches,
        private readonly LoginLinkService $links,
        private readonly AuditLogService $audit,
    ) {}

    /** May this person change that one? Only when they hold nothing you lack, and work where you work. */
    public function mayManage(User $by, User $person): bool
    {
        return $by->hasRole('Superuser') || ($person->roles->every(fn (Role $r) => $this->permissions->mayGive($by, $r))
            && ($this->branches->mayAll($by) || ! $this->branches->mayAll($person)) && ($this->branches->mayTogether($by) || ! $this->branches->mayTogether($person)) && $this->shareABranch($by, $person));
    }

    /** @return Collection<int, Role> */
    public function rolesFor(User $by)
    {
        return Role::orderBy('name')->get()->filter(fn (Role $r) => $this->permissions->mayGive($by, $r))
            ->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->label(), 'description' => $r->description, 'all_branches' => $r->isSuperuser() || $r->hasRouteAccess('branch.all')])->values();
    }

    /** @param array{name:string,email:?string,username:?string,role_id:int,branches:list<int>,home:int} $data */
    public function create(array $data, User $by): User
    {
        return DB::transaction(function () use ($data, $by) {
            $user = User::create(['name' => $data['name'], 'email' => ($data['email'] ?? null) ?: null, 'username' => ($data['username'] ?? null) ?: $this->username($data['name']),
                'password' => Hash::make(Str::random(40)), 'status' => 'active']);
            $this->place($user, $data, $by);

            return $user;
        });
    }

    public function update(User $user, array $data, User $by): void
    {
        DB::transaction(function () use ($user, $data, $by) {
            $user->update(['name' => $data['name'], 'email' => ($data['email'] ?? null) ?: null, 'username' => ($data['username'] ?? null) ?: $user->username]);
            $this->place($user, $data, $by);
        });
    }

    public function switchOff(User $user, User $by): void
    {
        $this->keepAnOwner($user);
        if ($user->is($by)) {
            throw new RefusedException('You cannot switch off yourself.');
        }
        $user->update(['status' => 'inactive']);
        $this->signOutEverywhere($user);
    }

    /** Every phone and computer where this person is signed in must sign in again. */
    public function signOutEverywhere(User $user): void
    {
        $user->forceFill(['signed_out_at' => now(), 'remember_token' => Str::random(60)])->saveQuietly();
        $this->audit->record('user.signed_out_everywhere', $user);
    }

    /** A link with which they choose their own password; works once, for two days. */
    public function link(User $user, User $by): string
    {
        return route('welcome.show', $this->links->create($user, now()->addDays(2), $by->id));
    }

    /** For staff without email: a first password to print. They must choose their own when they sign in. */
    public function firstPassword(User $user): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz';
        $password = '';
        for ($i = 0; $i < 9; $i++) {
            $password .= $i === 4 ? '-' : $letters[random_int(0, strlen($letters) - 1)];
        }
        $password = ucfirst($password).random_int(100, 999);
        $user->update(['password' => Hash::make($password), 'password_changed_at' => null, 'failed_login_attempts' => 0, 'locked_at' => null]);
        $this->signOutEverywhere($user);
        $this->audit->record('user.first_password', $user, note: 'A new first password was made');

        return $password;
    }

    private function place(User $user, array $data, User $by): void
    {
        $role = Role::findOrFail($data['role_id']);
        if (! $user->hasRole($role->name)) {
            if (! $this->permissions->mayGive($by, $role)) {
                throw new RefusedException('You cannot give a role that may do more than you.');
            }
            $this->keepAnOwner($user, $role);
            $before = $user->roles()->pluck('name')->all();
            $user->roles()->sync([$role->id => ['assigned_by' => $by->id]]);
            $user->unsetRelation('roles');
            $this->audit->record('user.role_changed', $user, ['role' => $before], ['role' => [$role->name]], userId: $by->id);
        }

        $wanted = collect($data['branches'] ?? [])->push($data['home'])->map(fn ($id) => (int) $id)->unique();
        $mine = $this->branches->reachableBy($by);
        $had = $user->branches()->pluck('branches.id');
        if ($mine !== null && $wanted->merge($had)->diff($mine)->isNotEmpty() && $wanted->sort()->values()->all() !== $had->sort()->values()->all()) {
            throw new RefusedException('You can only choose branches where you work yourself.');
        }
        $names = fn ($ids) => Branch::whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
        $user->branches()->sync($wanted->mapWithKeys(fn ($id) => [$id => ['is_home' => $id === (int) $data['home']]]));
        if ($had->sort()->values()->all() !== $wanted->sort()->values()->all()) {
            $this->audit->record('user.branches_changed', $user, ['branches' => $names($had)], ['branches' => $names($wanted)], userId: $by->id);
        }
    }

    /** @throws DomainException when this is the last owner */
    private function keepAnOwner(User $user, ?Role $next = null): void
    {
        if ($next?->isSuperuser() || ! $user->hasRole('Superuser')) {
            return;
        }
        $others = Role::where('name', 'Superuser')->first()->users()->where('status', 'active')->where('is_support', false)->where('auth_users.id', '!=', $user->id)->exists();
        if (! $others) {
            throw new RefusedException('This is the only owner. Make somebody else an owner first.');
        }
    }

    private function shareABranch(User $by, User $person): bool
    {
        $mine = $this->branches->reachableBy($by);

        return $mine === null || $person->branches()->whereIn('branches.id', $mine)->exists();
    }

    private function username(string $name): string
    {
        $base = Str::of($name)->ascii()->lower()->explode(' ')->first() ?: 'person';
        $base = preg_replace('/[^a-z0-9]/', '', $base) ?: 'person';
        $try = $base;
        for ($i = 2; User::where('username', $try)->exists(); $i++) {
            $try = $base.$i;
        }

        return $try;
    }
}
