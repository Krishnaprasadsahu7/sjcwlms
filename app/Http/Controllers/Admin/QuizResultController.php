<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonQuizReset;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\Quiz\QuizRegrader;
use App\Support\AnswerMatcher;
use App\Support\QuizReview;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Course staff review quiz attempts and accept typed answers the bank missed. */
class QuizResultController extends Controller
{
    public function index(Request $request, Course $course, QuizAttempts $quiz): View
    {
        Gate::authorize('update', $course);
        $quiz->finalizeExpiredForCourse($course, now());

        return $this->results($request, QuizDefinition::forCourse($course));
    }

    public function lesson(Request $request, Lesson $lesson, QuizAttempts $quiz): View
    {
        Gate::authorize('update', $lesson->course);
        $quiz->finalizeExpiredForCourse($lesson->course, now());

        return $this->results($request, QuizDefinition::forLesson($lesson));
    }

    private function results(Request $request, QuizDefinition $quiz): View
    {
        $course = $quiz->course;
        $lesson = $quiz->lesson;
        $data = $request->validate([
            'status' => ['nullable', 'in:passed,failed'],
            'q' => ['nullable', 'string', 'max:100'],
            'tab' => ['nullable', $lesson ? 'in:attempts,students,review' : 'in:attempts,review'],
        ]);
        $filters = ['status' => $data['status'] ?? null, 'q' => $data['q'] ?? null];

        $submitted = fn () => QuizAttempt::query()->where('quiz_attempts.lesson_id', $lesson?->id)->whereNotNull('submitted_at')
            ->whereHas('enrollment', fn ($e) => $e->where('course_id', $course->id));

        $attempts = $submitted()
            ->with(['enrollment.user.department'])
            ->select('quiz_attempts.*')
            // The attempt's number for its student, counting every attempt they started, as the student pages do.
            ->selectSub(QuizAttempt::studentNumberQuery(), 'number')
            ->when($filters['status'], fn ($query, $status) => $query->where('passed', $status === 'passed'))
            ->when($filters['q'], function ($query, $term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $query->whereHas('enrollment.user', fn ($u) => $u->where(fn ($w) => $w
                    ->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('roll_number', 'like', $like)));
            })
            ->orderByDesc('submitted_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $all = $submitted()->get(['id', 'enrollment_id', 'percent', 'passed']);
        $students = $all->pluck('enrollment_id')->unique()->count();
        $studentsPassed = $all->where('passed', true)->pluck('enrollment_id')->unique()->count();

        $review = $this->typedAnswersToReview($quiz);

        return view('admin.quiz.results', [
            'course' => $course->load('department'),
            'lesson' => $lesson,
            'students' => $lesson ? $this->lessonStudents($lesson) : null,
            'attempts' => $attempts,
            'filters' => $filters,
            'tab' => $data['tab'] ?? 'attempts',
            'summary' => [
                'attempts' => $all->count(),
                'students' => $students,
                'passed' => $studentsPassed,
                'pass_rate' => $students > 0 ? intdiv($studentsPassed * 100, $students) : null,
                'average' => $all->isNotEmpty() ? (int) round($all->avg('percent')) : null,
            ],
            'review' => $review,
            'reviewCount' => $review->sum('count'),
        ]);
    }

    /**
     * Everyone who has tried the lesson quiz, with the attempts that count for them now.
     *
     * @return Collection<int, array{enrollment: Enrollment, used: int, passed: bool, open: bool, reset_at: ?CarbonInterface}>
     */
    private function lessonStudents(Lesson $lesson): Collection
    {
        $attempts = fn () => QuizAttempt::query()->where('lesson_id', $lesson->id);
        $counted = $attempts()->afterReset()->afterLessonReset()->get(['enrollment_id', 'submitted_at', 'passed'])->groupBy('enrollment_id');
        $resets = LessonQuizReset::query()->where('lesson_id', $lesson->id)->get()->keyBy('enrollment_id');

        return Enrollment::query()->whereIn('id', $attempts()->select('enrollment_id'))->with('user')->get()
            ->sortBy(fn (Enrollment $e) => Str::lower($e->user->name))->values()
            ->map(function (Enrollment $e) use ($counted, $resets) {
                $own = $counted->get($e->id, collect());

                return [
                    'enrollment' => $e,
                    'used' => $own->whereNotNull('submitted_at')->count(),
                    'passed' => $own->whereNotNull('submitted_at')->contains('passed', true),
                    'open' => $own->whereNull('submitted_at')->isNotEmpty(),
                    'reset_at' => $resets->get($e->id)?->reset_at,
                ];
            });
    }

    public function show(QuizAttempt $attempt, QuizAttempts $quiz): View
    {
        $attempt->load('enrollment.user.department', 'enrollment.course.department');
        $enrollment = $attempt->enrollment;
        $course = $enrollment->course;
        Gate::authorize('update', $course);
        if ($quiz->finalizeExpiredForCourse($course, now()) > 0) {
            $attempt->refresh();
        }
        abort_if($attempt->isOpen(), 404);

        $answers = $attempt->answers()->get()->keyBy('question_id');
        $review = [];
        foreach ($attempt->questions_snapshot as $i => $q) {
            $review[] = QuizReview::question($q, $i + 1, $answers->get($q['id']), true);
        }

        // Only live fill-in questions of this attempt's quiz can take a newly accepted answer.
        $acceptable = $attempt->definition()->questions()->where('type', QuestionType::FillBlank->value)
            ->whereIn('id', array_column($review, 'id'))->pluck('id')->flip();

        return view('admin.quiz.attempt', [
            'attempt' => $attempt,
            'enrollment' => $enrollment,
            'course' => $course,
            'student' => $enrollment->user,
            'number' => $attempt->numberForStudent(),
            'review' => $review,
            'acceptable' => $acceptable,
        ]);
    }

    public function acceptAnswer(Request $request, Question $question, QuizRegrader $regrader): RedirectResponse
    {
        $course = $question->course;
        Gate::authorize('update', $course);

        if ($question->type !== QuestionType::FillBlank) {
            throw ValidationException::withMessages(['answer_text' => 'Only fill-in-the-blank questions take typed answers.']);
        }
        $blanks = max($question->blankCount(), ((int) $question->blankAnswers()->max('blank_index')) + 1);
        $data = $request->validate([
            'blank_index' => ['required', 'integer', 'min:0', 'max:'.($blanks - 1)],
            'answer_text' => ['required', 'string', 'max:255'],
            'from_attempt' => ['nullable', 'integer'],
        ]);
        if (AnswerMatcher::normalize($data['answer_text']) === '') {
            throw ValidationException::withMessages(['answer_text' => 'Type an answer to accept.']);
        }

        $answer = trim($data['answer_text']);
        $blank = (int) $data['blank_index'];
        $result = $regrader->accept($question, $blank, $answer);

        $back = isset($data['from_attempt'])
            ? QuizAttempt::whereKey($data['from_attempt'])->whereHas('enrollment', fn ($e) => $e->where('course_id', $course->id))->first()
            : null;
        $redirect = $back
            ? redirect()->route('admin.quiz-attempts.show', $back)
            : ($question->lesson_id === null
                ? redirect()->route('admin.courses.quiz.results', [$course, 'tab' => 'review'])
                : redirect()->route('admin.lessons.quiz.results', [$question->lesson_id, 'tab' => 'review']));

        $skipped = $this->skippedMessage($result['skipped']);
        if (! $result['added']) {
            $message = "\"{$answer}\" is already accepted for blank ".($blank + 1).'. Re-checked past attempts: '
                .($result['attempts'] === 0 ? 'none needed re-marking.' : $this->remarkedMessage($result['attempts'], $result['students_passed']));

            return $redirect->with('status', $message.$skipped)->with('status_tone', $result['attempts'] === 0 ? 'warning' : 'success');
        }

        $message = "Accepted \"{$answer}\". ".($result['attempts'] === 0
            ? 'No past attempts needed re-marking.'
            : $this->remarkedMessage($result['attempts'], $result['students_passed']));

        return $redirect->with('status', $message.$skipped);
    }

    /** "3 attempts re-marked, 2 students now pass." */
    private function remarkedMessage(int $attempts, int $passed): string
    {
        $message = $attempts.' '.Str::plural('attempt', $attempts).' re-marked';

        return $message.($passed > 0 ? ', '.$passed.' '.Str::plural('student', $passed).' now '.($passed === 1 ? 'passes' : 'pass').'.' : '.');
    }

    private function skippedMessage(int $skipped): string
    {
        if ($skipped === 0) {
            return '';
        }

        return ' '.$skipped.' older '.Str::plural('attempt', $skipped).' used a different version of this question and '
            .($skipped === 1 ? 'was' : 'were').' not changed.';
    }

    /**
     * Distinct wrong typed answers per blank of each live fill-in question, compared by
     * normalised value, most frequent first. Answers the live bank accepts are left out,
     * unless the attempt's own snapshot did not accept them: those were added in the question
     * editor (or by a re-grade that stopped part way) and are listed as `pending` so they can
     * be re-marked. Only attempts made on the question's current text are counted.
     *
     * @return Collection<int, array{question: Question, blanks: list<array{index: int, answers: list<array{text: string, students: int, pending: bool}>}>, count: int}>
     */
    private function typedAnswersToReview(QuizDefinition $quiz): Collection
    {
        $course = $quiz->course;
        $questions = $quiz->questions()->where('type', QuestionType::FillBlank->value)->with('blankAnswers')->get()->keyBy('id');
        if ($questions->isEmpty()) {
            return collect();
        }

        $accepted = [];
        foreach ($questions as $q) {
            foreach ($q->blankAnswers as $b) {
                $accepted[$q->id][$b->blank_index][] = $b->answer_text;
            }
        }

        // [question id][blank][state:normalised] => [spellings => [text => count], students => [enrollment id => true], pending => bool]
        $groups = [];
        $rows = QuizAnswer::query()
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'quiz_answers.quiz_attempt_id')
            ->join('enrollments', 'enrollments.id', '=', 'quiz_attempts.enrollment_id')
            ->where('enrollments.course_id', $course->id)
            ->where('quiz_attempts.lesson_id', $quiz->lesson?->id)
            ->whereNotNull('quiz_attempts.submitted_at')
            ->whereIn('quiz_answers.question_id', $questions->keys())
            ->where('quiz_answers.is_correct', false)
            ->select(['quiz_answers.id', 'quiz_answers.question_id', 'quiz_answers.text_answers', 'quiz_attempts.enrollment_id', 'quiz_attempts.questions_snapshot']);

        $tolerances = $questions->map(fn ($q) => $q->numeric_tolerance === null ? null : (float) $q->numeric_tolerance);
        $blankCounts = $questions->map(fn (Question $q) => $q->blankCount());
        foreach ($rows->lazyById(500, 'quiz_answers.id', 'id') as $row) {
            $live = $questions[$row->question_id];
            $snapshot = collect(json_decode((string) $row->getRawOriginal('questions_snapshot'), true) ?: [])
                ->first(fn ($sq) => (int) ($sq['id'] ?? 0) === (int) $row->question_id);
            // An older version of the question: its blanks may not line up with the live ones.
            if ($snapshot === null || (string) ($snapshot['text'] ?? '') !== (string) $live->text) {
                continue;
            }
            foreach ($row->text_answers ?? [] as $blank => $text) {
                if ($blank >= $blankCounts[$row->question_id] || ! is_string($text) || ($key = AnswerMatcher::normalize($text)) === '') {
                    continue;
                }
                $tolerance = $tolerances[$row->question_id];
                $pending = false;
                if (AnswerMatcher::matches($text, $accepted[$row->question_id][$blank] ?? [], $tolerance)) {
                    if (AnswerMatcher::matches($text, $snapshot['blanks'][$blank] ?? [], $tolerance)) {
                        continue;
                    }
                    $pending = true;
                }
                $slot = ($pending ? 'pending:' : 'review:').$key;
                $spelling = trim($text);
                $groups[$row->question_id][$blank][$slot]['spellings'][$spelling] = ($groups[$row->question_id][$blank][$slot]['spellings'][$spelling] ?? 0) + 1;
                $groups[$row->question_id][$blank][$slot]['students'][$row->enrollment_id] = true;
                $groups[$row->question_id][$blank][$slot]['pending'] = $pending;
            }
        }

        return $questions->filter(fn ($q) => isset($groups[$q->id]))->map(function (Question $q) use ($groups) {
            $blanks = [];
            ksort($groups[$q->id]);
            foreach ($groups[$q->id] as $blank => $byKey) {
                $items = [];
                foreach ($byKey as $group) {
                    arsort($group['spellings']);
                    $items[] = ['text' => (string) array_key_first($group['spellings']), 'students' => count($group['students']), 'pending' => $group['pending']];
                }
                usort($items, fn ($a, $b) => [$b['students'], $a['text']] <=> [$a['students'], $b['text']]);
                $blanks[] = ['index' => (int) $blank, 'answers' => $items];
            }

            return ['question' => $q, 'blanks' => $blanks, 'count' => array_sum(array_map(fn ($b) => count($b['answers']), $blanks))];
        })->values();
    }
}
