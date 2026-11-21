<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\LearnerExport;
use App\Services\LearnerReport;
use App\Services\Quiz\QuizAttempts;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lets a department see which students, from any department, are learning its courses. */
class LearnerController extends Controller
{
    /** Passed enrolments without a certificate healed per course learners page load. */
    private const HEAL_LIMIT = 5;

    /** All courses the user manages, with learners grouped by home department. */
    public function index(Request $request): View
    {
        [$report, $department] = $this->overview($request);

        return view('admin.learners.index', [
            'summary' => $report->summary(),
            'courses' => $report->courses(),
            'departments' => $request->user()->isSuperAdmin() ? Department::orderBy('name')->get() : collect(),
            'department' => $department,
        ]);
    }

    public function exportIndex(Request $request): StreamedResponse
    {
        [$report, $department] = $this->overview($request);
        Audit::log('learners.exported', $department, ['scope' => 'overview']);

        $name = 'learners-'.($department?->code ?? ($request->user()->department?->code ?? 'all')).'-'.now()->format('Y-m-d').'.xlsx';

        return LearnerExport::download($report->rows(), true, strtolower($name));
    }

    /** One course's learners, filterable by home department, status and search. */
    public function course(Request $request, Course $course): View
    {
        Gate::authorize('viewLearners', $course);
        $filters = $this->filters($request);
        // Abandoned timed attempts are graded before the report reads quiz status.
        app(QuizAttempts::class)->finalizeExpiredForCourse($course, now());
        $this->healCertificates($course);
        $report = LearnerReport::forCourse($course);
        $summary = $report->summary();

        return view('admin.learners.course', [
            'course' => $course->load('department')->loadCount('lessons'),
            'summary' => $summary,
            'rows' => $report->rows($filters)->paginate(25)->withQueryString(),
            'filters' => $filters,
            'homeDepartments' => $summary['by_department'],
        ]);
    }

    public function exportCourse(Request $request, Course $course): StreamedResponse
    {
        Gate::authorize('viewLearners', $course);
        $filters = $this->filters($request);
        // Abandoned timed attempts are graded before the report reads quiz status.
        app(QuizAttempts::class)->finalizeExpiredForCourse($course, now());
        Audit::log('learners.exported', $course, array_filter(['scope' => 'course'] + $filters, fn ($v) => $v !== null && $v !== ''));

        return LearnerExport::download(LearnerReport::forCourse($course)->rows($filters), false, 'learners-'.$course->slug.'-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Issue certificates that could not be issued at pass time (no template then, or a
     * render failure), for at most HEAL_LIMIT passed enrolments per request. Enrolments with a
     * certificate of any status in the current pass cycle are skipped: a revoke is final until
     * a reset. The loop stops at the first failure, since the rest would likely fail the same way.
     */
    private function healCertificates(Course $course): void
    {
        if ($course->effectiveTemplate()?->latestVersion()->exists() !== true) {
            return;
        }
        $issuer = app(CertificateIssuer::class);
        $candidates = Enrollment::query()
            ->where('course_id', $course->id)
            ->whereNotNull('completed_lessons_at')
            ->whereNotNull('passed_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('certificates')
                ->whereColumn('certificates.user_id', 'enrollments.user_id')
                ->whereColumn('certificates.course_id', 'enrollments.course_id')
                ->where(fn ($c) => $c->whereNull('enrollments.attempts_reset_at')
                    ->orWhereColumn('certificates.issued_at', '>=', 'enrollments.attempts_reset_at')))
            ->orderBy('id')
            ->limit(self::HEAL_LIMIT)
            ->get();

        foreach ($candidates as $enrollment) {
            if ($issuer->issueIfEligible($enrollment) === null) {
                break;
            }
        }
    }

    /** @return array{0: LearnerReport, 1: Department|null} */
    private function overview(Request $request): array
    {
        Gate::authorize('viewAny', Course::class);
        $user = $request->user();
        $courses = Course::query()->visibleTo($user);

        $department = null;
        if ($user->isSuperAdmin()) {
            $id = $request->validate(['department' => ['nullable', 'integer', 'exists:departments,id']])['department'] ?? null;
            if ($id) {
                $department = Department::find($id);
                $courses->where('department_id', $department->id);
            }
        }

        app(QuizAttempts::class)->finalizeExpiredForCourses($courses, now());

        return [new LearnerReport($courses), $department];
    }

    /** @return array{home_department: string|null, status: string|null, quiz: string|null, q: string|null} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'home_department' => ['nullable', 'regex:/^(none|\d+)$/'],
            'status' => ['nullable', 'in:completed,in_progress'],
            'quiz' => ['nullable', 'in:passed,failed,not_attempted'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'home_department' => $data['home_department'] ?? null,
            'status' => $data['status'] ?? null,
            'quiz' => $data['quiz'] ?? null,
            'q' => $data['q'] ?? null,
        ];
    }
}
