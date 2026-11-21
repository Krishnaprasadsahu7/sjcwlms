<?php

namespace App\Http\Controllers\Student;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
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

    public function show(Request $request, Course $course): View
    {
        $user = $request->user();
        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();

        if ($enrollment) {
            abort_if($course->status === CourseStatus::Draft, 404);
        } else {
            abort_unless($course->isOpenForEnrolment(), 404);
        }

        $course->load('department')->loadCount('lessons');
        $lessons = $course->lessons;
        $progress = $enrollment ? $enrollment->progress()->get()->keyBy('lesson_id') : collect();

        return view('student.courses.show', compact('course', 'enrollment', 'lessons', 'progress'));
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->isOpenForEnrolment(), 404);

        Enrollment::firstOrCreate(
            ['user_id' => $request->user()->id, 'course_id' => $course->id],
            ['enrolled_at' => now()],
        );

        return redirect()->route('student.courses.show', $course);
    }
}
