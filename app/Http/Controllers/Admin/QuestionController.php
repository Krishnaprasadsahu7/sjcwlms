<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuestionRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Services\Quiz\QuestionWriter;
use App\Services\Quiz\QuizDefinition;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function __construct(private QuestionWriter $writer) {}

    public function create(Course $course): View
    {
        Gate::authorize('update', $course);

        return view('admin.quiz.question-form', ['course' => $course, 'lesson' => null, 'question' => null]);
    }

    public function createForLesson(Lesson $lesson): View
    {
        Gate::authorize('update', $lesson->course);

        return view('admin.quiz.question-form', ['course' => $lesson->course, 'lesson' => $lesson, 'question' => null]);
    }

    public function store(QuestionRequest $request, Course $course): RedirectResponse
    {
        return $this->add($request, QuizDefinition::forCourse($course));
    }

    public function storeForLesson(QuestionRequest $request, Lesson $lesson): RedirectResponse
    {
        return $this->add($request, QuizDefinition::forLesson($lesson));
    }

    public function edit(Question $question): View
    {
        Gate::authorize('update', $question->course);
        $question->load('options', 'blankAnswers', 'lesson');

        return view('admin.quiz.question-form', ['course' => $question->course, 'lesson' => $question->lesson, 'question' => $question]);
    }

    public function update(QuestionRequest $request, Question $question): RedirectResponse
    {
        DB::transaction(fn () => $this->writer->save($question, $request->validated()));
        Audit::log('question.updated', $question, $this->auditDetails($question) + ['type' => $question->type->value]);

        return $this->toQuizPage($question->course_id, $question->lesson_id)->with('status', 'Question updated.');
    }

    public function destroy(Question $question): RedirectResponse
    {
        Gate::authorize('update', $question->course);
        $details = $this->auditDetails($question);
        $back = $this->toQuizPage($question->course_id, $question->lesson_id);
        // Answered questions stay (soft-deleted) so past attempts keep their reference.
        $used = QuizAnswer::where('question_id', $question->id)->exists();
        $used ? $question->delete() : $question->forceDelete();
        Audit::log('question.deleted', null, $details + ['question_id' => $question->id, 'soft' => $used]);

        return $back->with('status', 'Question deleted.');
    }

    public function reorder(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        return $this->applyOrder($request, QuizDefinition::forCourse($course));
    }

    public function reorderForLesson(Request $request, Lesson $lesson): RedirectResponse
    {
        Gate::authorize('update', $lesson->course);

        return $this->applyOrder($request, QuizDefinition::forLesson($lesson));
    }

    /** Append a new question to the quiz. */
    private function add(QuestionRequest $request, QuizDefinition $quiz): RedirectResponse
    {
        $question = new Question(['course_id' => $quiz->course->id, 'lesson_id' => $quiz->lesson?->id]);
        DB::transaction(function () use ($question, $quiz, $request) {
            $question->position = ((int) $quiz->questions()->lockForUpdate()->max('position')) + 1;
            $this->writer->save($question, $request->validated());
        });
        Audit::log('question.created', $question, $this->auditDetails($question) + ['type' => $question->type->value]);

        return $this->toQuizPage($question->course_id, $question->lesson_id)->with('status', 'Question added.');
    }

    private function applyOrder(Request $request, QuizDefinition $quiz): RedirectResponse
    {
        $raw = $request->input('question_ids');
        $ids = is_array($raw) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $raw) : [];
        $current = $quiz->questions()->pluck('id')->map(fn ($v) => (string) $v)->all();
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
        Audit::log('question.reordered', $quiz->lesson ?? $quiz->course);

        return $this->toQuizPage($quiz->course->id, $quiz->lesson?->id)->with('status', 'Question order saved.');
    }

    /** @return array<string, int> */
    private function auditDetails(Question $question): array
    {
        return ['course_id' => $question->course_id] + ($question->lesson_id ? ['lesson_id' => $question->lesson_id] : []);
    }

    /** The quiz page a question belongs to: its lesson's, else its course's. */
    private function toQuizPage(int $courseId, ?int $lessonId): RedirectResponse
    {
        return $lessonId === null
            ? redirect()->route('admin.courses.quiz.edit', $courseId)
            : redirect()->route('admin.lessons.quiz.edit', $lessonId);
    }
}
