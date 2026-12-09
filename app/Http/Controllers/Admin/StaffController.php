<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffRequest;
use App\Models\Department;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffController extends Controller
{
    private const LAST_SUPER_ADMIN = 'At least one active super admin is required.';

    public function index(Request $request): View
    {
        Gate::authorize('viewStaff', User::class);
        $actor = $request->user();
        abort_if(! $actor->isSuperAdmin() && $actor->department_id === null, 403);

        $query = User::with('department')
            ->whereIn('role', [Role::SuperAdmin->value, Role::DeptAdmin->value, Role::Faculty->value])
            ->orderBy('name');

        if ($actor->isSuperAdmin()) {
            if ($request->filled('department_id')) {
                $query->where('department_id', (int) $request->input('department_id'));
            }
        } else {
            $query->where('department_id', $actor->department_id);
        }

        return view('admin.staff.index', [
            'staff' => $query->get(),
            'departments' => $actor->isSuperAdmin() ? Department::orderBy('name')->get() : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('viewStaff', User::class);

        return view('admin.staff.create', ['departments' => $this->departmentsFor($request->user())]);
    }

    public function store(StaffRequest $request): RedirectResponse
    {
        $data = $request->validated();
        [$role, $department] = $this->resolveTarget($data);
        Gate::authorize('createStaff', [User::class, $role, $department]);

        $user = new User;
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $role,
            'department_id' => $department?->id,
            'status' => UserStatus::Active,
            'password' => Str::random(40),
        ]);
        $user->save();
        Audit::log('user.created', $user, ['role' => $role->value, 'department_id' => $department?->id]);

        try {
            Password::sendResetLink(['email' => $user->email]);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.staff.index')
                ->with('warning', 'Staff member created, but the set-password email could not be sent. Use “Forgot password” to resend.');
        }

        return redirect()->route('admin.staff.index')->with('status', 'Staff member added. A set-password email has been queued.');
    }

    public function edit(Request $request, User $user): View
    {
        Gate::authorize('manageStaff', $user);

        return view('admin.staff.edit', ['user' => $user, 'departments' => $this->departmentsFor($request->user())]);
    }

    public function update(StaffRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        [$role, $department] = $this->resolveTarget($data);
        Gate::authorize('createStaff', [User::class, $role, $department]);

        $from = $user->role;
        $fromDepartment = $user->department_id;
        if ($from !== $role && $this->isLastActiveSuperAdmin($user)) {
            throw ValidationException::withMessages(['role' => self::LAST_SUPER_ADMIN]);
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $role,
            'department_id' => $department?->id,
        ]);
        $changed = array_keys($user->getDirty());
        $user->save();

        // Course assignments belong to the old department and role, so they never follow a transfer.
        if ($from !== $role || $fromDepartment !== $user->department_id) {
            $courseIds = $user->assignedCourses()->pluck('courses.id')->all();
            if ($courseIds) {
                $user->assignedCourses()->detach();
                Audit::log('user.course_assignments_removed', $user, ['course_ids' => $courseIds]);
            }
        }

        if ($from !== $role) {
            Audit::log('user.role_changed', $user, ['from' => $from->value, 'to' => $role->value]);
        }
        if ($changed) {
            Audit::log('user.updated', $user, ['changed' => $changed]);
        }

        return redirect()->route('admin.staff.index')->with('status', 'Staff member updated.');
    }

    public function disable(User $user): RedirectResponse
    {
        Gate::authorize('manageStaff', $user);
        if ($this->isLastActiveSuperAdmin($user)) {
            throw ValidationException::withMessages(['status' => self::LAST_SUPER_ADMIN]);
        }
        $user->forceFill(['status' => UserStatus::Disabled])->save();
        Audit::log('user.disabled', $user);

        return back()->with('status', 'Staff member disabled.');
    }

    public function enable(User $user): RedirectResponse
    {
        Gate::authorize('manageStaff', $user);
        $user->forceFill(['status' => UserStatus::Active])->save();
        Audit::log('user.enabled', $user);

        return back()->with('status', 'Staff member enabled.');
    }

    /** @return array{0: Role, 1: ?Department} */
    private function resolveTarget(array $validated): array
    {
        $role = Role::from($validated['role']);
        $department = $role === Role::SuperAdmin ? null : Department::find($validated['department_id'] ?? null);

        return [$role, $department];
    }

    private function isLastActiveSuperAdmin(User $user): bool
    {
        return $user->role === Role::SuperAdmin
            && $user->isActive()
            && ! User::where('role', Role::SuperAdmin->value)
                ->where('status', UserStatus::Active->value)
                ->whereKeyNot($user->id)
                ->exists();
    }

    private function departmentsFor(User $actor)
    {
        return $actor->isSuperAdmin()
            ? Department::orderBy('name')->get()
            : Department::whereKey($actor->department_id)->get();
    }
}
