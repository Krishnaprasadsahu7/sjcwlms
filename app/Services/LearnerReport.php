<?php

namespace App\Services;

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
     * @param  array{home_department?: string|int|null, status?: string|null, q?: string|null}  $filters
     */
    public function rows(array $filters = []): Builder
    {
        $query = $this->enrollments()
            ->with(['user.department', 'course' => fn ($q) => $q->withCount('lessons')])
            ->withCount(['progress as completed_count' => fn ($q) => $q->whereNotNull('completed_at')])
            ->withMax('progress as last_activity_at', 'updated_at')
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
     * @return array{total: int, completed: int, in_progress: int, students: int, by_department: Collection<int, array{id: int|null, name: string, code: string|null, count: int}>}
     */
    public function summary(): array
    {
        $base = $this->enrollments();
        $total = (clone $base)->count();
        $completed = (clone $base)->whereNotNull('completed_lessons_at')->count();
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

    /** Lessons completed as a whole-number percent of the course's lessons (0–100). */
    public static function percent(Enrollment $enrollment): int
    {
        $lessons = (int) ($enrollment->course->lessons_count ?? 0);

        return $lessons > 0 ? min(100, intdiv((int) $enrollment->completed_count * 100, $lessons)) : 0;
    }
}
