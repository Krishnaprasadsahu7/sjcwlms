<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\Department;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GradeBandController extends Controller
{
    public function edit(Request $request, Department $department): View
    {
        Gate::authorize('manage', [CertificateTemplate::class, $department]);

        return view('admin.grade-bands.edit', [
            'department' => $department,
            'bands' => $department->gradeBands()->get(['min_percent', 'label']),
            'departments' => $request->user()->isSuperAdmin() ? Department::orderBy('name')->get() : collect(),
        ]);
    }

    /** Replace the department's bands. */
    public function update(Request $request, Department $department): RedirectResponse
    {
        Gate::authorize('manage', [CertificateTemplate::class, $department]);
        $data = $request->validate([
            'bands' => ['nullable', 'array', 'max:20'],
            'bands.*.min_percent' => ['required', 'integer', 'between:0,100', 'distinct'],
            'bands.*.label' => ['required', 'string', 'min:1', 'max:20'],
        ], [
            'bands.*.min_percent.distinct' => 'Each band needs a different starting percentage.',
        ], [
            'bands.*.min_percent' => 'band percentage',
            'bands.*.label' => 'grade',
        ]);

        $bands = collect($data['bands'] ?? [])
            ->map(fn (array $b) => ['min_percent' => (int) $b['min_percent'], 'label' => $b['label']])
            ->sortByDesc('min_percent')->values();

        DB::transaction(function () use ($department, $bands) {
            $department->gradeBands()->delete();
            $department->gradeBands()->createMany($bands->all());
        });
        Audit::log('grade_bands.updated', $department, ['bands' => $bands->all()]);

        return redirect()->route('admin.grade-bands.edit', $department)->with('status', 'Grade bands saved.');
    }
}
