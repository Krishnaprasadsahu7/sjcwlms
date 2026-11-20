<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentRequest;
use App\Models\Department;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        $query = User::with('department')->where('role', Role::Student->value)->orderBy('name');

        if ($actor->isSuperAdmin()) {
            if ($request->filled('department_id')) {
                $query->where('department_id', (int) $request->input('department_id'));
            }
        } else {
            $query->where('department_id', $actor->department_id);
        }

        return view('admin.students.index', [
            'students' => $query->get(),
            'departments' => $actor->isSuperAdmin() ? Department::orderBy('name')->get() : collect(),
        ]);
    }

    public function edit(Request $request, User $user): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless($user->role === Role::Student, 404);

        return view('admin.students.edit', ['user' => $user, 'departments' => Department::orderBy('name')->get()]);
    }

    public function update(StudentRequest $request, User $user): RedirectResponse
    {
        abort_unless($user->role === Role::Student, 404);
        $data = $request->validated();

        $user->fill([
            'name' => $data['name'],
            'roll_number' => $data['roll_number'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'department_id' => $data['department_id'] ?? null,
        ]);
        $user->forceFill(['status' => $data['status']]);
        $changed = array_keys($user->getDirty());
        $user->save();
        if ($changed) {
            Audit::log('student.updated', $user, ['changed' => $changed]);
        }

        return redirect()->route('admin.students.index')->with('status', 'Student updated.');
    }
}
