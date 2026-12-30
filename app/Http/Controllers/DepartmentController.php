<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListQuery;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DepartmentController extends Controller
{
    use ListQuery;

    public function index(Request $request)
    {
        $departments = $this->listApply(
            Department::with(['branch.company', 'head'])->withCount('employees'),
            $request,
            [
                'searchable' => ['name', 'code', 'branch.name'],
                'sortable' => ['name' => 'name', 'created_at' => 'created_at'],
                'defaultSort' => ['name' => 'asc'],
            ]
        )->pages(10)->withQueryString();

        return Inertia::render('Admin/Departments/Index', [
            'departments' => $departments,
            'filters' => $this->listFilters($request),
        ]);
    }

    public function create()
    {
        $branches = Branch::with('company')
            ->where('status', 'active')
            ->get();
        $employees = Employee::where('status', 'active')->orderBy('first_name')->get();

        return Inertia::render('Admin/Departments/Create', [
            'branches' => $branches,
            'employees' => $employees,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:departments,code',
            'description' => 'nullable|string',
            'head_id' => 'nullable|exists:employees,id',
            'status' => 'required|in:active,inactive',
            'work' => 'nullable|in:counter,workshop',
        ]);

        Department::create($validated);

        return redirect()->route('admin.departments.index')
            ->with('success', 'Department created successfully.');
    }

    public function show(Department $department)
    {
        return redirect()->route('admin.departments.edit', $department);
    }

    public function edit(Department $department)
    {
        $department->load('head');
        $branches = Branch::with('company')
            ->where('status', 'active')
            ->get();
        $employees = Employee::where('status', 'active')->orderBy('first_name')->get();

        return Inertia::render('Admin/Departments/Edit', [
            'department' => $department,
            'branches' => $branches,
            'employees' => $employees,
        ]);
    }

    public function update(Request $request, Department $department)
    {
        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:departments,code,'.$department->id,
            'description' => 'nullable|string',
            'head_id' => 'nullable|exists:employees,id',
            'status' => 'required|in:active,inactive',
            'work' => 'nullable|in:counter,workshop',
        ]);

        $department->update($validated);

        return redirect()->route('admin.departments.index')
            ->with('success', 'Department updated successfully.');
    }

    public function destroy(Department $department)
    {
        if ($department->employees()->exists()) {
            return redirect()->back()
                ->with('error', 'Cannot delete department with employees. Please reassign employees first.');
        }

        $department->delete();

        return redirect()->route('admin.departments.index')
            ->with('success', 'Department deleted successfully.');
    }

    public function toggleStatus(Department $department)
    {
        $department->update([
            'status' => $department->status === 'active' ? 'inactive' : 'active',
        ]);

        return redirect()->back()
            ->with('success', 'Department status updated successfully.');
    }
}
