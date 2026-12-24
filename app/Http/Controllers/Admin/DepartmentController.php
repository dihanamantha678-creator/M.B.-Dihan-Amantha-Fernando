<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartmentRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Departments and their teams (C07, FR-33): admins only (role:admin on the routes).
 * There is no delete: incidents, officers and teams point at departments, and that
 * history is kept (the same idea as deactivating users instead of deleting them, NFR-08).
 */
class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('admin.departments.index', [
            'departments' => Department::query()
                ->withCount([
                    'responseTeams',
                    'responseTeams as available_teams_count' => fn ($q) => $q->where('status', TeamStatus::Available),
                    'users as officers_count' => fn ($q) => $q->where('role', Role::DepartmentOfficer),
                ])
                ->with(['disasterTypes' => fn ($q) => $q->orderBy('name')])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.departments.create', ['department' => new Department]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        $department = Department::create($request->departmentAttributes());
        ActivityLog::record('department.created', "Added department {$department->code}: {$department->name}", $department);

        return redirect()->route('admin.departments.edit', $department)->with('status',
            "{$department->name} added. Add its response teams below, then choose on the Routing page which disaster types it receives.");
    }

    /** The department page: its details, its teams and what it receives. */
    public function edit(Department $department): View
    {
        $department->load([
            'responseTeams' => fn ($q) => $q->withCount('dispatches')->with(['members' => fn ($m) => $m->orderBy('name')])->orderBy('name'),
            'disasterTypes' => fn ($q) => $q->orderBy('name'),
        ]);

        return view('admin.departments.edit', [
            'department' => $department,
            'officers' => $department->users()->where('role', Role::DepartmentOfficer)->orderBy('name')->get(),
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $department->update($request->departmentAttributes()); // the code is never among them
        ActivityLog::record('department.updated', "Updated department {$department->code}", $department);

        return redirect()->route('admin.departments.edit', $department)->with('status', 'Changes saved.');
    }
}
