<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuizSettingsRequest;
use App\Models\Course;
use App\Services\Quiz\CompletionCatchUp;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QuizController extends Controller
{
    public function edit(Course $course): View
    {
        Gate::authorize('update', $course);
        $course->load('department');
        $questions = $course->questions()->with(['options', 'blankAnswers'])->get();

        return view('admin.quiz.edit', [
            'course' => $course,
            'questions' => $questions,
            'totalMarks' => (int) $questions->sum('marks'),
        ]);
    }

    public function update(QuizSettingsRequest $request, Course $course): RedirectResponse
    {
        $course->fill($request->settings());
        $changed = array_keys($course->getDirty());
        $course->save();
        if ($changed !== []) {
            Audit::log('quiz.settings_updated', $course, ['changed' => $changed]);
        }

        return redirect()->route('admin.courses.quiz.edit', $course)
            ->with('status', $changed === [] ? 'No changes to save.' : 'Quiz settings saved.');
    }

    /** "Final quiz needed to complete the course": department admins and super admins only, like the lesson quiz rules. */
    public function updateRequired(Request $request, Course $course): RedirectResponse
    {
        // Before validation, so anyone else is refused whatever they post.
        Gate::authorize('manageQuizRules', $course);
        $data = $request->validate(['final_quiz_required' => ['required', 'boolean']]);

        $old = $course->requiresFinalQuiz();
        $new = (bool) $data['final_quiz_required'];
        if ($old === $new) {
            return redirect()->route('admin.courses.quiz.edit', $course)->with('status', 'No changes to save.');
        }

        $course->forceFill(['final_quiz_required' => $new])->save();
        Audit::log('quiz.final_required_changed', $course, [
            'course_id' => $course->id,
            'old' => ['final_quiz_required' => $old],
            'new' => ['final_quiz_required' => $new],
        ]);

        // Turned off: students who already finished the lessons (and the certificate lesson quizzes) pass now.
        // Turned on: those already passed stay passed with their certificates; the others need the quiz.
        if (! $new) {
            app(CompletionCatchUp::class)->run($course);
        }

        return redirect()->route('admin.courses.quiz.edit', $course)
            ->with('status', $new ? 'Students now need to pass the final quiz to complete this course.' : 'Students now complete this course by finishing its lessons.');
    }
}
