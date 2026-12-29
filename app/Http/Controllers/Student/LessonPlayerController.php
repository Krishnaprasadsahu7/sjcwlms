<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\ImplausibleProgressException;
use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Services\Quiz\LessonGates;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\WatchTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LessonPlayerController extends Controller
{
    public function __construct(
        private readonly WatchTracker $tracker,
        private readonly LessonGates $gates,
        private readonly QuizAttempts $quiz,
    ) {}

    /** The player's heartbeat interval in seconds, never below 15 (spec section 14). */
    public static function heartbeatSeconds(): int
    {
        return max(15, (int) config('services.watch.heartbeat_seconds', 15));
    }

    public function show(Request $request, Lesson $lesson): View|RedirectResponse
    {
        $course = $lesson->course;
        $enrollment = Enrollment::forStudentOrFail($request->user(), $course);
        // Close an abandoned timed lesson attempt first: a pass in it may open this lesson.
        $this->quiz->finalizeExpired($enrollment, now());
        $enrollment->refresh();
        if ($locked = $this->locked($enrollment, $lesson)) {
            return $locked;
        }
        $course->load('department');

        // createOrFirst: two tabs opening the lesson at once must not trip the unique key.
        $progress = LessonProgress::createOrFirst(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            ['watched_intervals' => [], 'last_heartbeat_at' => now()],
        );

        // Time spent away from the page must not count towards the next heartbeat. A quick reload
        // keeps the clock, so the closing page's last beacon (sent after this request) still fits.
        $recent = $progress->last_heartbeat_at !== null
            && $progress->last_heartbeat_at->gt(now()->subSeconds(2 * self::heartbeatSeconds()));
        if (! $progress->wasRecentlyCreated && $progress->completed_at === null && ! $recent) {
            $progress->update(['last_heartbeat_at' => now()]);
        }

        // Watched enough already: 0% required, or the required percent was lowered since.
        if ($lesson->hasVideo() && $progress->completed_at === null
            && (int) $progress->percent_watched >= $course->requiredWatchPercent()) {
            $progress->update(['completed_at' => now()]);
        }

        if ($enrollment->completed_lessons_at === null) {
            $this->tracker->refreshCourseCompletion($enrollment);
        }

        $lessons = $course->lessons;
        $index = $lessons->search(fn ($l) => $l->id === $lesson->id);

        $lessonQuiz = null;
        if ($lesson->hasQuiz()) {
            $definition = QuizDefinition::forLesson($lesson);
            $lessonQuiz = [
                'definition' => $definition,
                'availability' => $this->quiz->availability($enrollment, now(), $definition),
                'bank' => $lesson->questions()->count(),
                'attempts' => $definition->attempts($enrollment)->whereNotNull('submitted_at')->get(),
            ];
        }

        return view('student.lessons.show', [
            'lessonQuiz' => $lessonQuiz,
            'locks' => $this->gates->locks($enrollment),
            'course' => $course,
            'lesson' => $lesson,
            'progress' => $progress,
            'lessons' => $lessons,
            'progressByLesson' => $enrollment->progress()->get()->keyBy('lesson_id'),
            'previous' => $index > 0 ? $lessons[$index - 1] : null,
            'next' => $lessons[$index + 1] ?? null,
            'required' => $course->requiredWatchPercent(),
        ]);
    }

    public function progress(Request $request, Lesson $lesson): JsonResponse
    {
        $enrollment = Enrollment::forStudentOrFail($request->user(), $lesson->course);
        if ($closed = $lesson->course->accessClosedMessage()) {
            // Before the start date or after the end date: as a lock, nothing is recorded.
            return response()->json(['message' => $closed], 423);
        }
        $blocker = $this->gates->blockingLesson($enrollment, $lesson);
        if ($blocker !== null) {
            // 423 Locked: the player stops sending, nothing is recorded.
            return response()->json(['message' => self::lockedMessage($enrollment, $blocker)], 423);
        }

        $data = $request->validate([
            'intervals' => ['required', 'array', 'max:50'],
            'intervals.*' => ['required', 'array', 'size:2'],
            'intervals.*.0' => ['required', 'numeric', 'min:0'],
            'intervals.*.1' => ['required', 'numeric', 'gt:intervals.*.0'],
        ]);

        $progress = LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)
            ->firstOr(fn () => abort(409, 'Open the lesson before sending progress.'));

        try {
            $result = $this->tracker->record($progress, $data['intervals'], now());
        } catch (ImplausibleProgressException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result->toArray());
    }

    public function read(Request $request, Lesson $lesson): RedirectResponse
    {
        $enrollment = Enrollment::forStudentOrFail($request->user(), $lesson->course);
        if ($locked = $this->locked($enrollment, $lesson)) {
            return $locked;
        }
        abort_if($lesson->hasVideo(), 422, 'Video lessons are completed by watching.');

        $progress = LessonProgress::createOrFirst(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            ['watched_intervals' => [], 'last_heartbeat_at' => now()],
        );
        $this->tracker->markRead($progress);

        return redirect()->route('student.lessons.show', $lesson)->with('status', 'Lesson marked as read.');
    }

    /**
     * Why a lesson is locked: "Finish “<lesson>” to unlock this lesson." while the blocking lesson is
     * not completed, otherwise "Pass the quiz in “<lesson>” to unlock this lesson."
     */
    public static function lockedMessage(Enrollment $enrollment, Lesson $blocker): string
    {
        return $enrollment->progressFor($blocker)?->completed_at === null
            ? 'Finish “'.$blocker->title.'” to unlock this lesson.'
            : 'Pass the quiz in “'.$blocker->title.'” to unlock this lesson.';
    }

    /**
     * A redirect to the course page when $lesson is closed: first by the course dates (before the start
     * date, after the end date), then by an earlier lesson or its quiz; null when it is open. The one
     * place a student's lesson lock is decided.
     */
    private function locked(Enrollment $enrollment, Lesson $lesson): ?RedirectResponse
    {
        if ($closed = $lesson->course->accessClosedMessage()) {
            return redirect()->route('student.courses.show', $lesson->course)
                ->with('status', $closed)->with('status_tone', 'warning');
        }
        $blocker = $this->gates->blockingLesson($enrollment, $lesson);

        return $blocker === null ? null : redirect()->route('student.courses.show', $lesson->course)
            ->with('status', self::lockedMessage($enrollment, $blocker))->with('status_tone', 'warning');
    }
}
