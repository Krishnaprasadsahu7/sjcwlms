<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Services\Quiz\LessonGates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LessonNotesController extends Controller
{
    /** The lesson's notes PDF, for enrolled students (404 otherwise) and staff who can edit the course (403 otherwise). */
    public function __invoke(Request $request, Lesson $lesson): StreamedResponse
    {
        $user = $request->user();
        $course = $lesson->course;

        if ($user->role === Role::Student) {
            $enrollment = Enrollment::forStudentOrFail($user, $course);
            // Notes are closed with the lessons before the start date and after the end date.
            abort_if($course->accessClosedMessage() !== null, 404);
            // Notes of a lesson locked by a lesson quiz gate are locked too.
            abort_if(app(LessonGates::class)->blockingLesson($enrollment, $lesson) !== null, 404);
        } else {
            Gate::forUser($user)->authorize('update', $course);
        }

        $disk = Storage::disk('local');
        abort_unless($lesson->notes_pdf_path && $disk->exists($lesson->notes_pdf_path), 404);

        return $disk->download($lesson->notes_pdf_path, Str::slug($lesson->title ?: 'lesson').'-notes.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
