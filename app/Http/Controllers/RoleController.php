<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\AuditLogService;
use App\Services\PermissionList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** What each role can do, as a yes/no list in plain words (config/permissions.php). */
class RoleController extends Controller
{
    public function __construct(private readonly PermissionList $permissions) {}

    public function index(): Response
    {
        return Inertia::render('Roles/Index', [
            'roles' => Role::withCount(['users' => fn ($q) => $q->where('status', 'active')->where('is_support', false)])->orderBy('name')->get()
                ->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->label(), 'key' => $r->name, 'description' => $r->description, 'people' => $r->users_count]),
        ]);
    }

    public function show(Request $request, Role $role): Response
    {
        return Inertia::render('Roles/Show', [
            'role' => ['id' => $role->id, 'name' => $role->label(), 'description' => $role->description, 'owner' => $role->isSuperuser(), 'people' => $role->users()->where('is_support', false)->count()],
            'groups' => $this->permissions->for($role, $request->user()),
            // Your own role is changed by somebody else, so nobody locks themselves out or helps themselves.
            'mine' => $request->user()->hasRole($role->name),
            'may_change' => $this->mayChange($request, $role),
        ]);
    }

    /** A new role starts as a copy, so nobody faces an empty list. */
    public function store(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:auth_roles,name', 'not_in:Owner'], 'copy_from' => ['required', 'exists:auth_roles,id'], 'description' => ['nullable', 'string', 'max:255']]);
        $from = Role::findOrFail($data['copy_from']);
        abort_unless($this->permissions->mayGive($request->user(), $from) && ! $from->isSuperuser(), 403, 'You cannot copy a role that may do more than you.');
        $role = DB::transaction(function () use ($data, $from) {
            $role = Role::create(['name' => $data['name'], 'description' => ($data['description'] ?? null) ?: "Copy of {$from->label()}"]);
            $role->systemRoutes()->sync($from->systemRoutes()->pluck('system_routes.id'));

            return $role;
        });
        $audit->record('role.created', $role, note: "Copy of {$from->label()}");

        return redirect()->route('auth.roles.show', $role)->with('success', "{$role->name} was made. Now choose what this role can do.");
    }

    public function update(Request $request, Role $role, AuditLogService $audit): RedirectResponse
    {
        abort_unless($this->mayChange($request, $role), 403, 'You cannot change this role.');
        $data = $request->validate(['description' => ['nullable', 'string', 'max:255'], 'answers' => ['array'], 'answers.*' => ['boolean']]);
        $before = $role->systemRoutes()->pluck('name')->sort()->values()->all();
        DB::transaction(function () use ($role, $data, $request) {
            $role->update(['description' => $data['description'] ?? $role->description]);
            $this->permissions->save($role, array_map(fn ($a) => (bool) $a, $data['answers'] ?? []), $request->user());
        });
        $after = $role->systemRoutes()->pluck('name')->sort()->values()->all();
        if ($before !== $after) {
            $audit->record('role.permissions_changed', $role, ['routes' => $before], ['routes' => $after],
                'Granted '.count(array_diff($after, $before)).', revoked '.count(array_diff($before, $after)));
        }

        return back()->with('success', "{$role->label()} was saved. It works at their next click.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        abort_unless($this->mayChange($request, $role), 403);
        if ($role->hasUsers()) {
            return back()->with('error', 'Somebody has this role. Give them another role first.');
        }
        $role->delete();

        return redirect()->route('auth.roles.index')->with('success', "{$role->label()} was removed.");
    }

    private function mayChange(Request $request, Role $role): bool
    {
        return ! $role->isSuperuser() && ! $request->user()->hasRole($role->name) && $request->user()->mayUse('auth.roles.update') && $this->permissions->mayGive($request->user(), $role);
    }
}
