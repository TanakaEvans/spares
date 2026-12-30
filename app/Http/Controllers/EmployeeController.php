<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListQuery;
use App\Models\Department;
use App\Models\Employee;
use App\Services\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff records: job, pay and next of kin. Signing in is a separate matter, on
 * People: a login made here would have needed a password somebody can guess.
 */
class EmployeeController extends Controller
{
    use ListQuery;

    public function index(Request $request): Response
    {
        $reach = app(BranchContext::class)->reachable();

        return Inertia::render('Admin/Employees/Index', [
            'employees' => $this->listApply(
                Employee::with(['branch:id,name', 'department:id,name', 'user:id,name'])
                    ->when($reach !== null, fn ($q) => $q->whereIn('branch_id', $reach))
                    ->when($request->integer('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
                    ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
                $request,
                ['searchable' => ['first_name', 'last_name', 'employee_number', 'phone', 'job_title', 'branch.name'],
                    'sortable' => ['first_name' => 'first_name', 'employee_number' => 'employee_number', 'status' => 'status'], 'defaultSort' => ['first_name' => 'asc']]
            )->pages(25)->withQueryString()->through(fn (Employee $e) => ['id' => $e->id, 'name' => $e->full_name, 'number' => $e->employee_number, 'job' => $e->job_title, 'phone' => $e->phone,
                'branch' => $e->branch?->name, 'status' => $e->status, 'user_id' => $e->user_id]),
            'branches' => app(BranchContext::class)->choices(),
            'filters' => $this->listFilters($request, ['branch_id', 'status']),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function show(Employee $employee): Response
    {
        return $this->form($employee);
    }

    public function edit(Employee $employee): RedirectResponse
    {
        return redirect()->route('admin.employees.show', $employee);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = Employee::create($this->validated($request));

        return redirect()->route('admin.employees.show', $employee)->with('success', "{$employee->full_name} was added.");
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->here($employee);
        $employee->update($this->validated($request, $employee));

        return back()->with('success', "{$employee->full_name} was saved.");
    }

    /** Somebody who left keeps their record; it is only marked. */
    public function toggleStatus(Employee $employee): RedirectResponse
    {
        $this->here($employee);
        $employee->update(['status' => $employee->status === 'active' ? 'inactive' : 'active']);

        return back()->with('success', "{$employee->full_name} is now ".($employee->status === 'active' ? 'working here.' : 'marked as left.').($employee->user_id && $employee->status !== 'active' ? ' Their login still works: switch it off on People.' : ''));
    }

    public function createUserAccount(Employee $employee): RedirectResponse
    {
        return $employee->user_id
            ? redirect()->route('auth.users.show', $employee->user_id)
            : redirect()->route('auth.users.create', ['employee' => $employee->id]);
    }

    private function form(?Employee $employee): Response
    {
        if ($employee) {
            $this->here($employee);
        }

        return Inertia::render('Admin/Employees/Form', [
            'employee' => $employee ? collect($employee->only(array_keys($this->rules($employee))))->merge(['id' => $employee->id, 'user_id' => $employee->user_id,
                'hire_date' => $employee->hire_date ? Carbon::parse($employee->hire_date)->toDateString() : null]) : null,
            'number' => $employee ? null : 'E'.str_pad((string) ((int) Employee::max('id') + 1), 3, '0', STR_PAD_LEFT),
            'branches' => app(BranchContext::class)->choices(),
            'departments' => Department::where('status', 'active')->orderBy('name')->get(['id', 'name', 'branch_id']),
        ]);
    }

    private function here(Employee $employee): void
    {
        $reach = app(BranchContext::class)->reachable();
        abort_if($reach !== null && ! in_array($employee->branch_id, $reach, true), 403);
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        return $request->validate($this->rules($employee));
    }

    private function rules(?Employee $employee): array
    {
        return [
            'employee_number' => ['required', 'string', 'max:50', Rule::unique('employees')->ignore($employee)],
            'first_name' => ['required', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'],
            'national_id' => ['nullable', 'string', 'max:50'], 'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:500'],
            'branch_id' => ['required', 'exists:branches,id'], 'department_id' => ['nullable', 'exists:departments,id'], 'job_title' => ['nullable', 'string', 'max:255'],
            'hire_date' => ['nullable', 'date'], 'employment_type' => ['required', 'in:full_time,part_time,contract,intern'], 'salary' => ['nullable', 'numeric', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:255'], 'bank_account' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'], 'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
        ];
    }
}
