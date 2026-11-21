<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || in_array($user->role, [Role::DeptAdmin, Role::Faculty], true);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->role === Role::DeptAdmin && $user->department_id !== null);
    }

    /** Also covers publishing, archiving and lesson management. */
    public function update(User $user, Course $course): bool
    {
        if ($this->assignFaculty($user, $course)) {
            return true;
        }

        // The department check stops a stale assignment from following a transferred faculty member.
        return $user->role === Role::Faculty
            && $user->department_id !== null
            && $user->department_id === $course->department_id
            && $course->faculty()->where('users.id', $user->id)->exists();
    }

    public function assignFaculty(User $user, Course $course): bool
    {
        return $user->isSuperAdmin()
            || ($user->role === Role::DeptAdmin
                && $user->department_id !== null
                && $user->department_id === $course->department_id);
    }
}
