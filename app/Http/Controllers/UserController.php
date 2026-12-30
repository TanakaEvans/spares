<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListQuery;
use App\Mail\DocumentMail;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Platform\Services\TwoStep;
use App\Services\AuditLogService;
use App\Services\BranchContext;
use App\Services\DocumentIdentityService;
use App\Services\PeopleService;
use App\Services\PermissionList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** People: everybody who can sign in (docs/product/12 §12.6). */
class UserController extends Controller
{
    use ListQuery;

    public function __construct(private readonly PeopleService $people, private readonly BranchContext $branches) {}

    public function index(Request $request): Response
    {
        $reach = $this->branches->reachable();
        $people = $this->listApply(
            User::with('roles', 'branches:id,name')->where('is_support', false)
                ->when($reach !== null, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $reach)))
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
                ->when($request->string('role')->toString(), fn ($q, $r) => $q->whereHas('roles', fn ($x) => $x->where('auth_roles.id', (int) $r)->orWhere('auth_roles.name', $r))),
            $request,
            ['searchable' => ['name', 'email', 'username'], 'sortable' => ['name' => 'name', 'status' => 'status', 'last_login_at' => 'last_login_at'],
                'dateColumn' => 'created_at', 'defaultSort' => ['status' => 'asc', 'name' => 'asc']]
        )->pages(25)->withQueryString();

        return Inertia::render('Admin/Users/Index', [
            'people' => $people->through(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'role' => $u->roles->map->label()->join(', '), 'status' => $u->status,
                'branches' => $this->where($u), 'last' => $u->last_login_at?->diffForHumans(), 'ready' => $u->password_changed_at !== null]),
            'roles' => Role::orderBy('name')->get()->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->label()]),
            'filters' => $this->listFilters($request, ['status', 'role']),
        ]);
    }

    public function create(Request $request): Response
    {
        $employee = $request->integer('employee') ? Employee::whereNull('user_id')->find($request->integer('employee')) : null;

        return Inertia::render('Admin/Users/Create', $this->choices($request->user()) + [
            'person' => ['name' => $employee?->full_name ?? '', 'email' => $employee?->email ?? '', 'home' => $employee?->branch_id, 'employee_id' => $employee?->id],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate(['how' => ['required', 'in:email,link,password'], 'employee_id' => ['nullable', 'integer', 'exists:employees,id']]);
        if ($data['how'] === 'email') {
            $request->validate(['email' => ['required']], ['email.required' => 'Enter an email address, or choose another way to let them in.']);
        }
        $user = $this->people->create($data, $request->user());
        if (! empty($data['employee_id'])) {
            Employee::whereKey($data['employee_id'])->whereNull('user_id')->update(['user_id' => $user->id]);
        }

        return $this->letIn($user, $data['how'], $request->user());
    }

    public function show(Request $request, User $user, PermissionList $permissions): Response
    {
        $this->authorizePerson($request->user(), $user, false);
        $me = $request->user();
        $role = $user->roles->first();

        return Inertia::render('Admin/Users/Show', $this->choices($me) + [
            'person' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'username' => $user->username, 'status' => $user->status, 'role_id' => $role?->id, 'role' => $user->roles->map->label()->join(', '),
                'branches' => $user->branches->pluck('id'), 'home' => $user->branches->firstWhere('pivot.is_home', true)?->id ?? $user->branches->first()?->id, 'where' => $this->where($user),
                'last' => $user->last_login_at?->diffForHumans(), 'ready' => $user->password_changed_at !== null, 'locked' => $user->locked_at !== null, 'me' => $user->is($me), 'two_step' => $user->two_factor_confirmed_at !== null],
            'may_change' => $this->people->mayManage($me, $user) && $me->mayUse('auth.users.update'),
            'can' => $role ? collect($permissions->for($role, $me))->map(fn ($g) => ['group' => $g['group'], 'lines' => collect($g['lines'])->where('has', '!=', 'no')->pluck('label')->values()])->filter(fn ($g) => $g['lines']->isNotEmpty())->values() : [],
            'did' => $me->mayUse('admin.audit-log.index') ? AuditLog::where('user_id', $user->id)->latest('id')->limit(10)->get()->map(fn ($l) => ['id' => $l->id, 'what' => ucfirst(str_replace(['.', '_', '-'], ' ', $l->action)), 'label' => $l->label ?? $l->note, 'when' => $l->created_at->diffForHumans()]) : null,
            'invite' => $request->session()->get('invite'),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizePerson($request->user(), $user);
        $this->people->update($user, $this->validated($request, $user), $request->user());

        return back()->with('success', "{$user->name} was saved.");
    }

    /** A new way in for somebody who forgot their password: by email, by link, or printed. */
    public function letInAgain(Request $request, User $user): RedirectResponse
    {
        $this->authorizePerson($request->user(), $user);
        $how = $request->validate(['how' => ['required', 'in:email,link,password']])['how'];
        abort_if($user->status !== 'active' || ($how === 'email' && ! $user->email), 422);

        return $this->letIn($user, $how, $request->user());
    }

    public function signOut(Request $request, User $user): RedirectResponse
    {
        $this->authorizePerson($request->user(), $user);
        $this->people->signOutEverywhere($user);

        return $user->is($request->user()) ? redirect()->route('login') : back()->with('success', "{$user->name} must sign in again everywhere.");
    }

    public function unlock(Request $request, User $user, AuditLogService $audit): RedirectResponse
    {
        $this->authorizePerson($request->user(), $user);
        $user->update(['locked_at' => null, 'failed_login_attempts' => 0]);
        $audit->record('user.unlocked', $user);

        return back()->with('success', "{$user->name} can sign in again.");
    }

    /** For a lost phone. Their password stays as it is. */
    public function twoStepOff(Request $request, User $user, TwoStep $twoStep, AuditLogService $audit): RedirectResponse
    {
        $this->authorizePerson($request->user(), $user);
        abort_if($user->is($request->user()), 422); // for yourself: My sign-in, with your password
        $twoStep->forget($user);
        $audit->record('user.two_step_off', $user);

        return back()->with('success', "{$user->name} can sign in with the password only.");
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $this->authorizePerson($request->user(), $user);
        if ($user->status === 'active') {
            $this->people->switchOff($user, $request->user());

            return back()->with('success', "{$user->name} can no longer sign in. What they did stays in the books.");
        }
        $user->update(['status' => 'active']);

        return back()->with('success', "{$user->name} can sign in again.");
    }

    private function letIn(User $user, string $how, User $by): RedirectResponse
    {
        $to = redirect()->route('auth.users.show', $user);
        if ($how === 'password') {
            return $to->with('invite', ['password' => $this->people->firstPassword($user), 'username' => $user->username, 'address' => route('login')]);
        }
        $link = $this->people->link($user, $by);
        if ($how === 'link') {
            return $to->with('invite', ['link' => $link]);
        }
        if (config('mail.default') === 'log') { // nothing leaves this computer until email is set up
            return $to->with('warning', 'Email is not set up yet. Give them this link yourself.')->with('invite', ['link' => $link]);
        }
        try {
            $shop = app(DocumentIdentityService::class)->for();
            Mail::to($user->email)->send(new DocumentMail(subjectLine: 'Your login', heading: "Welcome, {$user->name}",
                bodyText: "Press this link to choose your password. It works once, for two days.\n\n{$link}\n\nYour username is {$user->username}.", identity: $shop));

            return $to->with('success', "An email with a link is on its way to {$user->email}.");
        } catch (\Throwable $e) {
            Log::error('people.invite_email_failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return $to->with('warning', 'The email could not be sent. Give them this link yourself.')->with('invite', ['link' => $link]);
        }
    }

    private function choices(User $me): array
    {
        $mine = $this->branches->reachable();

        return ['roles' => $this->people->rolesFor($me), 'branches' => Branch::where('status', 'active')->when($mine !== null, fn ($q) => $q->whereIn('id', $mine))->orderByDesc('is_main_branch')->orderBy('name')->get(['id', 'name'])];
    }

    private function where(User $user): string
    {
        return $this->branches->mayAll($user) ? 'All branches' : ($this->branches->mayTogether($user) ? 'All branches of the company' : ($user->branches->pluck('name')->join(', ') ?: 'Main branch'));
    }

    private function authorizePerson(User $me, User $person, bool $change = true): void
    {
        abort_if($person->is_support, 404);
        $reach = $this->branches->reachable();
        abort_if($reach !== null && $person->branches()->whereIn('branches.id', $reach)->doesntExist(), 403);
        abort_if($change && ! $this->people->mayManage($me, $person), 403, 'This person may do more than you, so you cannot change them.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('auth_users')->ignore($user)],
            'username' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('auth_users')->ignore($user)],
            'role_id' => ['required', 'exists:auth_roles,id'],
            'branches' => ['array'],
            'branches.*' => ['integer', 'exists:branches,id'],
            'home' => ['required', 'integer', Rule::exists('branches', 'id')->where('status', 'active')],
        ], ['username.regex' => 'Use letters, numbers, dots and dashes only.', 'role_id.required' => 'Choose what this person does.', 'home.required' => 'Choose where this person works.']);
    }
}
