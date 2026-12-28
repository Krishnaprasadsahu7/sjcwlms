<?php

namespace App\Http\Controllers;

use App\Models\Course;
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
            ->select(['id', 'course_id', 'position', 'title', 'is_preview', 'youtube_video_id', 'video_duration_seconds'])
            ->withExists('questions as has_quiz')
            ->get();

        return view('courses.preview', [
            'course' => $course,
            'lessons' => $lessons,
            'first' => $lessons->first->isPublicPreview(),
            'totalSeconds' => (int) $lessons->sum('video_duration_seconds'),
            'hasCourseQuiz' => $course->questions()->exists(),
        ]);
    }
}
