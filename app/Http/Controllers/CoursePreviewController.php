<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lesson;
use App\Services\PublicCatalogue;
use Illuminate\View\View;

/**
 * The public page of one course: what it contains, and the lessons marked as free preview.
 * Nothing about students, and no notes, PDFs or quiz questions, is loaded for it.
 */
class CoursePreviewController extends Controller
{
    public function __invoke(Course $course): View
    {
        abort_unless($course->isOpenForEnrolment(), 404);

        $course->load(['department', 'faculty' => PublicCatalogue::teachers()]);
        // Only these columns: notes must not even reach the view.
        $lessons = $course->lessons()
            ->select(['id', 'course_id', 'position', 'title', 'is_preview', 'youtube_video_id', 'video_duration_seconds', 'video_status'])
            ->withExists('questions as has_quiz')
            ->get();

        $previews = $lessons->filter->isPublicPreview();

        return view('courses.preview', [
            'course' => $course,
            'lessons' => $lessons,
            // A video the daily check found unavailable only when there is no other.
            'first' => $previews->first(fn (Lesson $lesson) => ! $lesson->isVideoUnavailable()) ?? $previews->first(),
            'totalSeconds' => (int) $lessons->sum('video_duration_seconds'),
            'hasCourseQuiz' => $course->questions()->exists(),
        ]);
    }
}
