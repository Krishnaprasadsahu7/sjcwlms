<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartmentRequest;
use App\Models\Department;
use App\Support\Audit;
use App\Support\ImageReencoder;
use Illuminate\Database\Eloquent\Collection;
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
            $data['logo_path'] = ImageReencoder::storePublicLogo((string) file_get_contents($request->file('logo')->getRealPath()));
        }
        $department = Department::create($data);
        Audit::log('department.created', $department, ['code' => $department->code]);

        return redirect()->route('admin.departments.index')->with('status', 'Department created.');
    }

    public function edit(Department $department): View
    {
        Gate::authorize('update', $department);

        return view('admin.departments.edit', [
            'department' => $department,
            'templates' => $this->templateOptions($department),
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $data = $request->safe()->except('logo');
        $old = null;
        if ($request->hasFile('logo')) {
            $old = $department->logo_path;
            $data['logo_path'] = ImageReencoder::storePublicLogo((string) file_get_contents($request->file('logo')->getRealPath()));
        }
        $department->fill($data);
        $changed = array_keys($department->getDirty());
        try {
            $department->save();
        } catch (\Throwable $e) {
            if (isset($data['logo_path'])) {
                Storage::disk('public')->delete($data['logo_path']);
            }
            throw $e;
        }
        if ($old) {
            Storage::disk('public')->delete($old);
        }
        Audit::log('department.updated', $department, ['changed' => $changed]);
        if (in_array('default_template_id', $changed, true)) {
            Audit::log('template.default_set', $department, ['department_id' => $department->id, 'template_id' => $department->default_template_id]);
        }

        return redirect()
            ->route($request->user()->isSuperAdmin() ? 'admin.departments.index' : 'admin.dashboard')
            ->with('status', 'Department updated.');
    }

    /** Non-archived templates of the department, plus the current default even if it was archived since. */
    private function templateOptions(Department $department): Collection
    {
        return $department->certificateTemplates()
            ->where(fn ($q) => $q->where('is_archived', false)->when($department->default_template_id, fn ($q, $id) => $q->orWhere('id', $id)))
            ->orderBy('name')->get();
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
