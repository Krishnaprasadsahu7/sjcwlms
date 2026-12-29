<?php

namespace App\Http\Controllers\Student;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Quiz\LessonGates;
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

    public function show(Request $request, Course $course, WatchTracker $tracker, QuizAttempts $quiz, CertificateIssuer $issuer, LessonGates $gates): View
    {
        $user = $request->user();
        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();

        if ($enrollment) {
            abort_if($course->status === CourseStatus::Draft, 404);
        } else {
            abort_unless($course->isListed(), 404);
        }

        if ($enrollment) {
            // Close an abandoned timed attempt first (course or lesson quiz), so the page shows its real
            // state; a lesson quiz pass in it may also open a gate before completion is checked below.
            $quiz->finalizeExpired($enrollment, now());
            $enrollment->refresh();
            // The course is already loaded: the completion and pass checks below need not load it again.
            $enrollment->setRelation('course', $course);
        }

        if ($enrollment && ($enrollment->completed_lessons_at === null || $enrollment->passed_at === null)) {
            // Heals completion after a lesson is deleted or two lessons completed at once, and passes a
            // student of a course that needs no final quiz (a switch turned off after they finished).
            $tracker->refreshCourseCompletion($enrollment);
        }

        $course->load('department');
        $lessons = $course->lessons()->withCount('questions')->get();
        $progress = $enrollment ? $enrollment->progress()->get()->keyBy('lesson_id') : collect();

        $availability = null;
        $locks = [];
        $lessonQuizPassed = [];
        $certificateLesson = null;
        $gateLesson = null;
        if ($enrollment) {
            $availability = $quiz->availability($enrollment, now());
            $locks = $gates->locks($enrollment);
            foreach ($lessons->where('questions_count', '>', 0) as $lesson) {
                $lessonQuizPassed[$lesson->id] = $gates->passed($enrollment, $lesson);
            }
            // Only while a certificate may still come: none of any status in this pass cycle (a revoke is final until a reset).
            $certificateThisCycle = Certificate::where('user_id', $enrollment->user_id)->where('course_id', $enrollment->course_id)
                ->when($enrollment->attempts_reset_at !== null, fn ($q) => $q->where('issued_at', '>=', $enrollment->attempts_reset_at))
                ->exists();
            // Without a final quiz the certificate lesson quizzes are what is left once the lessons are done.
            $passedOrLessonsDone = $enrollment->passed_at !== null
                || (! $course->requiresFinalQuiz() && $enrollment->completed_lessons_at !== null);
            // After the end date no lesson quiz can be passed any more, so none is named as the way to the certificate.
            if ($passedOrLessonsDone && ! $certificateThisCycle && ! $course->hasEnded()) {
                $certificateLesson = $gates->firstUnpassedForCertificate($enrollment);
            }
            // Without a final quiz card to say so, a "must pass to move on" quiz holding up completion is named here.
            if (! $course->requiresFinalQuiz() && $enrollment->completed_lessons_at === null && ! $course->hasEnded()) {
                $gateLesson = $gates->firstUnpassedGate($enrollment);
            }

            if ($enrollment->passed_at !== null && $enrollment->completed_lessons_at !== null) {
                // Heals a certificate that could not be issued at pass time (no template, render failure).
                $issuer->issueIfEligible($enrollment);
            }
        }

        return view('student.courses.show', compact('course', 'enrollment', 'lessons', 'progress', 'availability', 'locks', 'lessonQuizPassed', 'certificateLesson', 'gateLesson'));
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->isListed(), 404);

        if (! $course->isOpenForEnrolment()) {
            // Already enrolled: the course page says what is still open to them.
            if (Enrollment::where('user_id', $request->user()->id)->where('course_id', $course->id)->exists()) {
                return redirect()->route('student.courses.show', $course);
            }

            return redirect()->route('student.courses.show', $course)
                ->with('status', $course->enrolmentClosedMessage())
                ->with('status_tone', 'warning');
        }

        // createOrFirst: a double-click must not trip the unique key.
        Enrollment::createOrFirst(
            ['user_id' => $request->user()->id, 'course_id' => $course->id],
            ['enrolled_at' => now()],
        );

        return redirect()->route('student.courses.show', $course);
    }
}
