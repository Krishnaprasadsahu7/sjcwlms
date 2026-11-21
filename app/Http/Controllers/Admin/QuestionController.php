<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuestionRequest;
use App\Models\Course;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function create(Course $course): View
    {
        Gate::authorize('update', $course);

        return view('admin.quiz.question-form', ['course' => $course, 'question' => null]);
    }

    public function store(QuestionRequest $request, Course $course): RedirectResponse
    {
        $question = new Question(['course_id' => $course->id]);
        DB::transaction(function () use ($question, $course, $request) {
            $question->position = ((int) $course->questions()->lockForUpdate()->max('position')) + 1;
            $this->save($question, $request);
        });
        Audit::log('question.created', $question, ['course_id' => $course->id, 'type' => $question->type->value]);

        return redirect()->route('admin.courses.quiz.edit', $course)->with('status', 'Question added.');
    }

    public function edit(Question $question): View
    {
        Gate::authorize('update', $question->course);
        $question->load('options', 'blankAnswers');

        return view('admin.quiz.question-form', ['course' => $question->course, 'question' => $question]);
    }

    public function update(QuestionRequest $request, Question $question): RedirectResponse
    {
        DB::transaction(fn () => $this->save($question, $request));
        Audit::log('question.updated', $question, ['course_id' => $question->course_id, 'type' => $question->type->value]);

        return redirect()->route('admin.courses.quiz.edit', $question->course_id)->with('status', 'Question updated.');
    }

    public function destroy(Question $question): RedirectResponse
    {
        Gate::authorize('update', $question->course);
        $courseId = $question->course_id;
        // Answered questions stay (soft-deleted) so past attempts keep their reference.
        $used = QuizAnswer::where('question_id', $question->id)->exists();
        $used ? $question->delete() : $question->forceDelete();
        Audit::log('question.deleted', null, ['course_id' => $courseId, 'question_id' => $question->id, 'soft' => $used]);

        return redirect()->route('admin.courses.quiz.edit', $courseId)->with('status', 'Question deleted.');
    }

    public function reorder(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $raw = $request->input('question_ids');
        $ids = is_array($raw) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $raw) : [];
        $current = $course->questions()->pluck('id')->map(fn ($v) => (string) $v)->all();
        $a = $ids;
        $b = $current;
        sort($a);
        sort($b);
        if ($a !== $b) {
            abort(422, 'The question list does not match this quiz.');
        }
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                Question::whereKey($id)->update(['position' => $i + 1]);
            }
        });
        Audit::log('question.reordered', $course);

        return redirect()->route('admin.courses.quiz.edit', $course)->with('status', 'Question order saved.');
    }

    /** Fills and saves the question, replacing its options and accepted answers. Call inside a transaction. */
    private function save(Question $question, QuestionRequest $request): void
    {
        $type = QuestionType::from($request->validated('type'));
        $question->type = $type;
        $question->text = $request->validated('text');
        $question->marks = (int) $request->validated('marks');
        $question->explanation = $request->validated('explanation');
        $question->allow_multiple = $type === QuestionType::Mcq && $request->boolean('allow_multiple');
        $tolerance = $type === QuestionType::FillBlank ? $request->validated('numeric_tolerance') : null;
        $question->numeric_tolerance = $tolerance === null ? null : (float) $tolerance;
        $question->save();

        $question->options()->delete();
        $question->blankAnswers()->delete();

        if ($type === QuestionType::Mcq) {
            foreach (array_values($request->validated('options')) as $i => $option) {
                $question->options()->create([
                    'text' => $option['text'],
                    'is_correct' => filter_var($option['correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'position' => $i + 1,
                ]);
            }
        } elseif ($type === QuestionType::TrueFalse) {
            $answer = $request->validated('correct') === 'true';
            $question->options()->create(['text' => 'True', 'is_correct' => $answer, 'position' => 1]);
            $question->options()->create(['text' => 'False', 'is_correct' => ! $answer, 'position' => 2]);
        } else {
            foreach (array_values($request->validated('blanks')) as $i => $raw) {
                foreach (QuestionRequest::acceptedAnswers($raw) as $answer) {
                    $question->blankAnswers()->create(['blank_index' => $i, 'answer_text' => $answer]);
                }
            }
        }
    }
}
