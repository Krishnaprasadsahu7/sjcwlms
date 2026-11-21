<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuizSettingsRequest;
use App\Models\Course;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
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
}
