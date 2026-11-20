<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartmentRequest;
use App\Models\Department;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Department::class);

        return view('admin.departments.index', ['departments' => Department::orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('create', Department::class);

        return view('admin.departments.create');
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('logo');
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('departments', 'public');
        }
        $department = Department::create($data);
        Audit::log('department.created', $department, ['code' => $department->code]);

        return redirect()->route('admin.departments.index')->with('status', 'Department created.');
    }

    public function edit(Department $department): View
    {
        Gate::authorize('update', $department);

        return view('admin.departments.edit', compact('department'));
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $data = $request->safe()->except('logo');
        if ($request->hasFile('logo')) {
            $old = $department->logo_path;
            $data['logo_path'] = $request->file('logo')->store('departments', 'public');
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }
        $department->fill($data);
        $changed = array_keys($department->getDirty());
        $department->save();
        Audit::log('department.updated', $department, ['changed' => $changed]);

        return redirect()
            ->route($request->user()->isSuperAdmin() ? 'admin.departments.index' : 'admin.dashboard')
            ->with('status', 'Department updated.');
    }

    public function deactivate(Department $department): RedirectResponse
    {
        Gate::authorize('deactivate', $department);
        $department->update(['active' => false]);
        Audit::log('department.deactivated', $department);

        return back()->with('status', 'Department deactivated.');
    }

    public function activate(Department $department): RedirectResponse
    {
        Gate::authorize('deactivate', $department);
        $department->update(['active' => true]);
        Audit::log('department.activated', $department);

        return back()->with('status', 'Department activated.');
    }
}
