<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\CertificateTemplate;
use App\Models\Department;
use App\Models\User;

/**
 * Certificate design (templates, assets, grade bands) belongs to a department. Call
 * manage as Gate::authorize('manage', [CertificateTemplate::class, $department]).
 */
class CertificateTemplatePolicy
{
    /** The templates area: the super admin, or a dept admin who has a department. */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->role === Role::DeptAdmin && $user->department_id !== null);
    }

    public function manage(User $user, Department $department): bool
    {
        return $user->isSuperAdmin()
            || ($user->role === Role::DeptAdmin && $user->isStaffOf($department));
    }

    public function update(User $user, CertificateTemplate $template): bool
    {
        $department = $template->department;

        return $department !== null && $this->manage($user, $department);
    }
}
