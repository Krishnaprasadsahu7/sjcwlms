<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is learning a set of courses: one row per enrolment, with the student's home
 * department and progress. Students may come from any department.
 */
class LearnerReport
{
    /** @param  Builder<Course>  $courses */
    public function __construct(private Builder $courses) {}

    public static function forCourse(Course $course): self
    {
        return new self(Course::query()->whereKey($course->getKey()));
    }

    /** Enrolments in the report's courses, before any filter. */
    public function enrollments(): Builder
    {
        return Enrollment::query()->whereIn('enrollments.course_id', $this->courses->clone()->select('courses.id'));
    }

    /**
     * Enrolment rows with everything a row needs loaded up front (no per-row queries).
     *
     * @param  array{home_department?: string|int|null, status?: string|null, quiz?: string|null, q?: string|null}  $filters
     */
    public function rows(array $filters = []): Builder
    {
        $query = $this->enrollments()
            ->with(['user.department', 'passingAttempt', 'course' => fn ($q) => $q->withCount('lessons')])
            ->withCount(['progress as completed_count' => fn ($q) => $q->whereNotNull('completed_at')])
            ->withMax('progress as last_activity_at', 'updated_at')
            ->withCount(['currentAttempts as submitted_attempts_count' => fn ($q) => $q->whereNotNull('submitted_at')])
            ->withMax(['currentAttempts as best_percent' => fn ($q) => $q->whereNotNull('submitted_at')], 'percent')
            ->addSelect([
                'certificate_number' => $this->latestCertificate('number'),
                'certificate_revoked_at' => $this->latestCertificate('revoked_at'),
            ])
            ->orderByDesc('enrollments.enrolled_at')
            ->orderByDesc('enrollments.id');

        $home = $filters['home_department'] ?? null;
        if ($home === 'none') {
            $query->whereHas('user', fn ($u) => $u->whereNull('department_id'));
        } elseif ($home !== null && $home !== '') {
            $query->whereHas('user', fn ($u) => $u->where('department_id', (int) $home));
        }

        match ($filters['status'] ?? null) {
            'completed' => $query->whereNotNull('enrollments.completed_lessons_at'),
            'in_progress' => $query->whereNull('enrollments.completed_lessons_at'),
            default => null,
        };

        $submitted = fn ($a) => $a->whereNotNull('submitted_at');
        $passing = fn ($a) => $a->where('passed', true)->whereNotNull('submitted_at');
        // On a course that needs no final quiz, passing the course (passed_at) is what "passed" means.
        $passedWithoutQuiz = fn ($q) => $q->whereNotNull('enrollments.passed_at')
            ->whereHas('course', fn ($c) => $c->where('final_quiz_required', false));
        match ($filters['quiz'] ?? null) {
            'passed' => $query->where(fn ($q) => $q->whereHas('currentAttempts', $passing)->orWhere($passedWithoutQuiz)),
            'failed' => $query->whereHas('currentAttempts', $submitted)->whereDoesntHave('currentAttempts', $passing)
                ->whereHas('course', fn ($c) => $c->where('final_quiz_required', true)),
            'not_attempted' => $query->whereDoesntHave('currentAttempts', $submitted)->whereNot($passedWithoutQuiz),
            default => null,
        };

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->whereHas('user', fn ($u) => $u->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('roll_number', 'like', $like)));
        }

        return $query;
    }

    /**
     * Totals for the whole report (filters are not applied).
     *
     * @return array{total: int, completed: int, passed_quiz: int, in_progress: int, students: int, by_department: Collection<int, array{id: int|null, name: string, code: string|null, count: int}>}
     */
    public function summary(): array
    {
        $base = $this->enrollments();
        $total = (clone $base)->count();
        $completed = (clone $base)->whereNotNull('completed_lessons_at')->count();
        $passedQuiz = (clone $base)->whereNotNull('passed_at')->count();
        $students = (clone $base)->distinct()->count('enrollments.user_id');

        $counts = (clone $base)
            ->join('users', 'users.id', '=', 'enrollments.user_id')
            ->select('users.department_id', DB::raw('count(*) as aggregate'))
            ->groupBy('users.department_id')
            ->pluck('aggregate', 'department_id');

        $departments = Department::whereIn('id', $counts->keys()->filter())->get()->keyBy('id');

        $byDepartment = $counts->map(function ($count, $departmentId) use ($departments) {
            $department = $departmentId ? $departments->get($departmentId) : null;

            return [
                'id' => $department?->id,
                'name' => $department?->name ?? 'No home department',
                'code' => $department?->code,
                'count' => (int) $count,
            ];
        })->sortByDesc('count')->values();

        return [
            'total' => $total,
            'completed' => $completed,
            'passed_quiz' => $passedQuiz,
            'in_progress' => $total - $completed,
            'students' => $students,
            'by_department' => $byDepartment,
        ];
    }

    /** The report's courses with learner, completed and lesson counts. */
    public function courses(): Collection
    {
        return $this->courses->clone()
            ->with('department')
            ->withCount([
                'enrollments as learners_count',
                'enrollments as completed_count' => fn ($q) => $q->whereNotNull('completed_lessons_at'),
                'lessons',
            ])
            ->orderBy('title')
            ->get();
    }

    /**
     * One column of the student's certificate for the row's course: the active one, or else
     * the latest revoked one. Matched on user and course, like Certificate::active() checks.
     */
    private function latestCertificate(string $column): Builder
    {
        return Certificate::query()->select('certificates.'.$column)
            ->whereColumn('certificates.user_id', 'enrollments.user_id')
            ->whereColumn('certificates.course_id', 'enrollments.course_id')
            ->orderByRaw('certificates.revoked_at is null desc')
            ->orderByDesc('certificates.id')
            ->limit(1);
    }

    /** The row's certificate number, "PHAR-2026-000123 (revoked)", or null when none was issued. */
    public static function certificateLabel(Enrollment $enrollment): ?string
    {
        if ($enrollment->certificate_number === null) {
            return null;
        }

        return $enrollment->certificate_number.($enrollment->certificate_revoked_at !== null ? ' (revoked)' : '');
    }

    /**
     * "Passed 18/20 (90%)", "Failed (2 attempts)" or "Not attempted"; on a course that needs no final
     * quiz, "Passed without final quiz" once the course is passed and "No final quiz" before.
     */
    public static function quizStatus(Enrollment $enrollment): string
    {
        $pass = $enrollment->passingAttempt;
        if ($pass) {
            return 'Passed '.$pass->marks_obtained.'/'.$pass->marks_total.' ('.(int) $pass->percent.'%)';
        }
        if (! $enrollment->course->requiresFinalQuiz()) {
            return $enrollment->passed_at !== null ? 'Passed without final quiz' : 'No final quiz';
        }
        $n = (int) $enrollment->submitted_attempts_count;

        return $n > 0 ? 'Failed ('.$n.' '.($n === 1 ? 'attempt' : 'attempts').')' : 'Not attempted';
    }

    /** How the quiz status is shown: success (passed), warning (attempted, not passed) or none. */
    public static function quizTone(Enrollment $enrollment): string
    {
        return match (true) {
            $enrollment->passingAttempt !== null => 'success',
            ! $enrollment->course->requiresFinalQuiz() => $enrollment->passed_at !== null ? 'success' : 'none',
            (int) $enrollment->submitted_attempts_count > 0 => 'warning',
            default => 'none',
        };
    }

    /** Best percent over submitted attempts, or null when none. */
    public static function bestPercent(Enrollment $enrollment): ?int
    {
        return $enrollment->best_percent === null ? null : (int) $enrollment->best_percent;
    }

    /** Lessons completed as a whole-number percent of the course's lessons (0–100). */
    public static function percent(Enrollment $enrollment): int
    {
        $lessons = (int) ($enrollment->course->lessons_count ?? 0);

        return $lessons > 0 ? min(100, intdiv((int) $enrollment->completed_count * 100, $lessons)) : 0;
    }
}
