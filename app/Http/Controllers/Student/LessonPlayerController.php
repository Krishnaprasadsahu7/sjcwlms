<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\ImplausibleProgressException;
use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Services\WatchTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LessonPlayerController extends Controller
{
    public function __construct(private readonly WatchTracker $tracker) {}

    /** The player's heartbeat interval in seconds, never below 15 (spec section 14). */
    public static function heartbeatSeconds(): int
    {
        return max(15, (int) config('services.watch.heartbeat_seconds', 15));
    }

    public function show(Request $request, Lesson $lesson): View
    {
        $course = $lesson->course;
        $enrollment = Enrollment::forStudentOrFail($request->user(), $course);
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

        return view('student.lessons.show', [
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
        abort_if($lesson->hasVideo(), 422, 'Video lessons are completed by watching.');

        $progress = LessonProgress::createOrFirst(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            ['watched_intervals' => [], 'last_heartbeat_at' => now()],
        );
        $this->tracker->markRead($progress);

        return redirect()->route('student.lessons.show', $lesson)->with('status', 'Lesson marked as read.');
    }
}
