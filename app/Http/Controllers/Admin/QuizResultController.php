<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizRegrader;
use App\Support\AnswerMatcher;
use App\Support\QuizReview;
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
        $data = $request->validate([
            'status' => ['nullable', 'in:passed,failed'],
            'q' => ['nullable', 'string', 'max:100'],
            'tab' => ['nullable', 'in:attempts,review'],
        ]);
        $filters = ['status' => $data['status'] ?? null, 'q' => $data['q'] ?? null];

        $submitted = fn () => QuizAttempt::query()->whereNotNull('submitted_at')
            ->whereHas('enrollment', fn ($e) => $e->where('course_id', $course->id));

        $attempts = $submitted()
            ->with(['enrollment.user.department'])
            ->select('quiz_attempts.*')
            // The attempt's number for its student, counting every attempt they started, as the student pages do.
            ->selectSub(QuizAttempt::query()->from('quiz_attempts as earlier')->selectRaw('count(*)')
                ->whereColumn('earlier.enrollment_id', 'quiz_attempts.enrollment_id')
                ->whereColumn('earlier.id', '<=', 'quiz_attempts.id'), 'number')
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

        $review = $this->typedAnswersToReview($course);

        return view('admin.quiz.results', [
            'course' => $course->load('department'),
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

        // Only live fill-in questions of this course can take a newly accepted answer.
        $acceptable = $course->questions()->where('type', QuestionType::FillBlank->value)
            ->whereIn('id', array_column($review, 'id'))->pluck('id')->flip();

        return view('admin.quiz.attempt', [
            'attempt' => $attempt,
            'enrollment' => $enrollment,
            'course' => $course,
            'student' => $enrollment->user,
            'number' => $enrollment->attempts()->where('id', '<=', $attempt->id)->count(),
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
            : redirect()->route('admin.courses.quiz.results', [$course, 'tab' => 'review']);

        if (! $result['added']) {
            return $redirect->with('status', "\"{$answer}\" is already accepted for blank ".($blank + 1).'.')->with('status_tone', 'warning');
        }

        return $redirect->with('status', $this->acceptedMessage($answer, $result['attempts'], $result['students_passed']));
    }

    private function acceptedMessage(string $answer, int $attempts, int $passed): string
    {
        $message = "Accepted \"{$answer}\". ";
        if ($attempts === 0) {
            return $message.'No past attempts needed re-marking.';
        }
        $message .= $attempts.' '.Str::plural('attempt', $attempts).' re-marked';

        return $message.($passed > 0 ? ', '.$passed.' '.Str::plural('student', $passed).' now '.($passed === 1 ? 'passes' : 'pass').'.' : '.');
    }

    /**
     * Distinct wrong typed answers per blank of each live fill-in question, compared by
     * normalised value, most frequent first. Answers the bank now accepts are left out.
     *
     * @return Collection<int, array{question: Question, blanks: list<array{index: int, answers: list<array{text: string, students: int}>}>, count: int}>
     */
    private function typedAnswersToReview(Course $course): Collection
    {
        $questions = $course->questions()->where('type', QuestionType::FillBlank->value)->with('blankAnswers')->get();
        if ($questions->isEmpty()) {
            return collect();
        }

        $accepted = [];
        foreach ($questions as $q) {
            foreach ($q->blankAnswers as $b) {
                $accepted[$q->id][$b->blank_index][] = $b->answer_text;
            }
        }

        // [question id][blank][normalised] => [spellings => [text => count], students => [enrollment id => true]]
        $groups = [];
        $rows = QuizAnswer::query()
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'quiz_answers.quiz_attempt_id')
            ->join('enrollments', 'enrollments.id', '=', 'quiz_attempts.enrollment_id')
            ->where('enrollments.course_id', $course->id)
            ->whereNotNull('quiz_attempts.submitted_at')
            ->whereIn('quiz_answers.question_id', $questions->pluck('id'))
            ->where('quiz_answers.is_correct', false)
            ->select(['quiz_answers.id', 'quiz_answers.question_id', 'quiz_answers.text_answers', 'quiz_attempts.enrollment_id']);

        $tolerances = $questions->mapWithKeys(fn ($q) => [$q->id => $q->numeric_tolerance === null ? null : (float) $q->numeric_tolerance]);
        foreach ($rows->lazyById(500, 'quiz_answers.id', 'id') as $row) {
            foreach ($row->text_answers ?? [] as $blank => $text) {
                if (! is_string($text) || ($key = AnswerMatcher::normalize($text)) === '') {
                    continue;
                }
                if (AnswerMatcher::matches($text, $accepted[$row->question_id][$blank] ?? [], $tolerances[$row->question_id])) {
                    continue;
                }
                $spelling = trim($text);
                $groups[$row->question_id][$blank][$key]['spellings'][$spelling] = ($groups[$row->question_id][$blank][$key]['spellings'][$spelling] ?? 0) + 1;
                $groups[$row->question_id][$blank][$key]['students'][$row->enrollment_id] = true;
            }
        }

        return $questions->filter(fn ($q) => isset($groups[$q->id]))->map(function (Question $q) use ($groups) {
            $blanks = [];
            ksort($groups[$q->id]);
            foreach ($groups[$q->id] as $blank => $byKey) {
                $items = [];
                foreach ($byKey as $group) {
                    arsort($group['spellings']);
                    $items[] = ['text' => (string) array_key_first($group['spellings']), 'students' => count($group['students'])];
                }
                usort($items, fn ($a, $b) => [$b['students'], $a['text']] <=> [$a['students'], $b['text']]);
                $blanks[] = ['index' => (int) $blank, 'answers' => $items];
            }

            return ['question' => $q, 'blanks' => $blanks, 'count' => array_sum(array_map(fn ($b) => count($b['answers']), $blanks))];
        })->values();
    }
}
