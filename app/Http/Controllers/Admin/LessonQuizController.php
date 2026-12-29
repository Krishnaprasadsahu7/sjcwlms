<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LessonQuizSettingsRequest;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Services\Quiz\QuizAttempts;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A lesson's quiz: course editors manage its questions and settings; department admins reset a student's attempts.
 * Every lesson quiz gates the next lesson and the course completion (LessonGates), so there are no per-lesson switches.
 */
class LessonQuizController extends Controller
{
    public function edit(Lesson $lesson): View
    {
        $course = $lesson->course;
        Gate::authorize('update', $course);
        $course->load('department');

        return view('admin.lessons.quiz', [
            'course' => $course,
            'lesson' => $lesson,
            'questions' => $lesson->questions()->with(['options', 'blankAnswers'])->get(),
        ]);
    }

    public function update(LessonQuizSettingsRequest $request, Lesson $lesson): RedirectResponse
    {
        return $this->save($lesson, $request->settings(), 'lesson_quiz.settings_updated', 'Quiz settings saved.');
    }

    public function reset(Request $request, Lesson $lesson, Enrollment $enrollment, QuizAttempts $attempts): RedirectResponse
    {
        Gate::authorize('resetLessonQuiz', $lesson->course);
        abort_unless((int) $enrollment->course_id === (int) $lesson->course_id, 404);

        $attempts->resetLessonQuiz($enrollment, $lesson, $request->user());

        return redirect()->route('admin.lessons.quiz.results', [$lesson, 'tab' => 'students'])
            ->with('status', "The lesson quiz was reset for {$enrollment->user->name}. They can try it again.");
    }

    /** @param  array<string, mixed>  $values  lesson columns */
    private function save(Lesson $lesson, array $values, string $action, string $message): RedirectResponse
    {
        $lesson->fill($values);
        $new = $lesson->getDirty();
        if ($new !== []) {
            $keys = array_keys($new);
            $old = array_combine($keys, array_map(fn ($k) => $lesson->getOriginal($k), $keys));
            $new = array_combine($keys, array_map(fn ($k) => $lesson->getAttribute($k), $keys));
            $lesson->save();
            Audit::log($action, $lesson, ['course_id' => $lesson->course_id, 'old' => $old, 'new' => $new]);
        }

        return redirect()->route('admin.lessons.quiz.edit', $lesson)
            ->with('status', $new === [] ? 'No changes to save.' : $message);
    }
}
