<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Department $department): bool
    {
        return $user->isSuperAdmin() || $this->isAdminOf($user, $department);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Department $department): bool
    {
        return $user->isSuperAdmin() || $this->isAdminOf($user, $department);
    }

    public function deactivate(User $user, Department $department): bool
    {
        return $user->isSuperAdmin();
    }

    private function isAdminOf(User $user, Department $department): bool
    {
        return $user->role === Role::DeptAdmin && $user->isStaffOf($department);
    }
}
