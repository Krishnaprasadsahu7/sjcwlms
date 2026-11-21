<?php

namespace App\Http\Controllers\Student;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Quiz\QuizAttempts;
use App\Services\WatchTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EnrollmentController extends Controller
{
    public function index(Request $request): View
    {
        $enrollments = $request->user()->enrollments()
            ->whereHas('course', fn ($q) => $q->where('status', '!=', CourseStatus::Draft->value))
            ->with(['course.department', 'course' => fn ($q) => $q->withCount('lessons')])
            ->withCount(['progress as completed_count' => fn ($q) => $q->whereNotNull('completed_at')])
            ->get()
            ->sortBy(fn ($e) => [$e->completed_lessons_at ? 1 : 0, $e->course->title])
            ->values();

        return view('student.courses.index', ['enrollments' => $enrollments]);
    }

    public function show(Request $request, Course $course, WatchTracker $tracker, QuizAttempts $quiz, CertificateIssuer $issuer): View
    {
        $user = $request->user();
        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();

        if ($enrollment) {
            abort_if($course->status === CourseStatus::Draft, 404);
        } else {
            abort_unless($course->isOpenForEnrolment(), 404);
        }

        if ($enrollment && $enrollment->completed_lessons_at === null) {
            // Heals completion after a lesson is deleted or two lessons completed at once.
            $tracker->refreshCourseCompletion($enrollment);
        }

        $course->load('department');
        $lessons = $course->lessons;
        $progress = $enrollment ? $enrollment->progress()->get()->keyBy('lesson_id') : collect();

        $availability = null;
        if ($enrollment) {
            // Close an abandoned timed attempt first, so the quiz card shows its real state.
            $quiz->finalizeExpired($enrollment, now());
            $enrollment->refresh();
            $availability = $quiz->availability($enrollment, now());

            if ($enrollment->passed_at !== null && $enrollment->completed_lessons_at !== null) {
                // Heals a certificate that could not be issued at pass time (no template, render failure).
                $issuer->issueIfEligible($enrollment);
            }
        }

        return view('student.courses.show', compact('course', 'enrollment', 'lessons', 'progress', 'availability'));
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->isOpenForEnrolment(), 404);

        // createOrFirst: a double-click must not trip the unique key.
        Enrollment::createOrFirst(
            ['user_id' => $request->user()->id, 'course_id' => $course->id],
            ['enrolled_at' => now()],
        );

        return redirect()->route('student.courses.show', $course);
    }
}
