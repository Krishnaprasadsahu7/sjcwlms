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

    /** Who is learning the course (students from any department) and how far they have got. */
    public function viewLearners(User $user, Course $course): bool
    {
        return $this->update($user, $course);
    }

    /** Quiz rules a course editor may not change: the final quiz switch, and resetting a student's lesson quiz. */
    public function manageQuizRules(User $user, Course $course): bool
    {
        return $this->assignFaculty($user, $course);
    }

    /** Give one student their attempts on a lesson quiz back. */
    public function resetLessonQuiz(User $user, Course $course): bool
    {
        return $this->manageQuizRules($user, $course);
    }

    public function assignFaculty(User $user, Course $course): bool
    {
        return $user->isSuperAdmin()
            || ($user->role === Role::DeptAdmin
                && $user->department_id !== null
                && $user->department_id === $course->department_id);
    }
}
