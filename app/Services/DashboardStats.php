<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Numbers for the staff dashboard. Everything about learning is computed over
 * Course::visibleTo($user), so a department admin or faculty member never sees
 * another department's enrolments.
 */
class DashboardStats
{
    /**
     * @return array{
     *     students: int, faculty: int, dept_admins: int, courses: int, departments: int|null, pending: int|null,
     *     enrolments: int, new_enrolments_7d: int, completed: int, passed: int, pass_rate: int|null,
     *     certificates: int, flagged_lessons: Collection<int, Lesson>, top_courses: Collection<int, Course>
     * }
     */
    public static function for(User $user): array
    {
        $super = $user->isSuperAdmin();
        $scope = fn ($q) => $super ? $q : $q->where('department_id', $user->department_id);
        $visible = fn () => Course::query()->visibleTo($user);

        $report = new LearnerReport($visible());
        $summary = $report->summary();

        $attempts = QuizAttempt::query()->whereIn('enrollment_id', $report->enrollments()->select('enrollments.id'));

        return [
            'students' => $scope(User::where('role', Role::Student)->where('status', '!=', UserStatus::Pending))->count(),
            'faculty' => $scope(User::where('role', Role::Faculty))->count(),
            'dept_admins' => $scope(User::where('role', Role::DeptAdmin))->count(),
            'courses' => $visible()->count(),
            'departments' => $super ? Department::where('active', true)->count() : null,
            'pending' => $super ? User::where('role', Role::Student)->where('status', UserStatus::Pending)->count() : null,

            'enrolments' => $summary['total'],
            'new_enrolments_7d' => $report->enrollments()->where('enrollments.created_at', '>=', now()->subDays(7))->count(),
            'completed' => $summary['completed'],
            'passed' => $summary['passed_quiz'],
            'pass_rate' => self::passRate($attempts),
            'certificates' => Certificate::active()->whereIn('course_id', $visible()->select('courses.id'))->count(),

            'flagged_lessons' => Lesson::videoUnavailable()
                ->whereIn('course_id', $visible()->select('courses.id'))
                ->with('course')->orderBy('course_id')->orderBy('position')->get(),
            'top_courses' => $visible()->with('department')
                ->withCount([
                    'enrollments as learners_count',
                    'enrollments as completed_count' => fn ($q) => $q->whereNotNull('completed_lessons_at'),
                    'enrollments as passed_count' => fn ($q) => $q->whereNotNull('passed_at'),
                ])
                ->orderByDesc('learners_count')->orderBy('title')->limit(8)->get(),
        ];
    }

    /**
     * Share of submitted, current-cycle course quiz attempts that passed (null when there are none).
     * Pass it a QuizAttempt query already limited to the enrolments (and dates) you care about.
     *
     * @param  Builder<QuizAttempt>  $attempts
     */
    public static function passRate(Builder $attempts): ?int
    {
        $attempts = $attempts->whereNull('lesson_id')->afterReset()->whereNotNull('submitted_at');
        $submitted = (clone $attempts)->count();

        return $submitted > 0 ? (int) round((clone $attempts)->where('passed', true)->count() * 100 / $submitted) : null;
    }
}
