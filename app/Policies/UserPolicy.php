<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;

class UserPolicy
{
    public function viewStaff(User $actor): bool
    {
        return $actor->isSuperAdmin() || $actor->role === Role::DeptAdmin;
    }

    /** Edit, disable or enable an existing staff member. */
    public function manageStaff(User $actor, User $target): bool
    {
        if ($target->role === Role::Student) {
            return false;
        }
        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $actor->role === Role::DeptAdmin
            && $target->role === Role::Faculty
            && $actor->department_id !== null
            && $target->department_id === $actor->department_id;
    }

    /** Create a staff member (or move/promote one) into the given role and department. */
    public function createStaff(User $actor, Role $role, ?Department $department): bool
    {
        if ($role === Role::Student) {
            return false;
        }
        if ($actor->isSuperAdmin()) {
            return $role === Role::SuperAdmin || $department !== null;
        }

        return $actor->role === Role::DeptAdmin
            && $role === Role::Faculty
            && $department !== null
            && $actor->department_id === $department->id;
    }
}
