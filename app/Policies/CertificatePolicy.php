<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

/**
 * Issued certificates. Viewing follows the course learners pages; revoke, reissue and reset
 * belong to the super admin and the dept admin of the course's department. Call
 * resetEnrollment as Gate::authorize('resetEnrollment', [Certificate::class, $enrollment]).
 */
class CertificatePolicy
{
    public function view(User $user, Certificate $certificate): bool
    {
        return $certificate->course !== null && $user->can('viewLearners', $certificate->course);
    }

    public function revoke(User $user, Certificate $certificate): bool
    {
        return $this->administers($user, $certificate->course);
    }

    public function reissue(User $user, Certificate $certificate): bool
    {
        return $this->administers($user, $certificate->course);
    }

    public function resetEnrollment(User $user, Enrollment $enrollment): bool
    {
        return $this->administers($user, $enrollment->course);
    }

    private function administers(User $user, ?Course $course): bool
    {
        return $course !== null
            && ($user->isSuperAdmin()
                || ($user->role === Role::DeptAdmin
                    && $user->department_id !== null
                    && $user->department_id === $course->department_id));
    }
}
