<?php

namespace App\Http\Controllers\Student;

use App\Enums\ShowAnswers;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizUnavailableException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The student's side of the quiz: start or resume, answer with autosave, submit, see the result.
 * Grading and timing live in QuizAttempts; this only checks ownership and shapes what is shown.
 */
class QuizAttemptController extends Controller
{
    public function __construct(private readonly QuizAttempts $quiz) {}

    public function start(Request $request, Course $course): RedirectResponse
    {
        $enrollment = Enrollment::forStudentOrFail($request->user(), $course);

        // Not wrapped in a transaction: start() commits the finalisation of an expired attempt even when it refuses.
        try {
            $attempt = $this->quiz->start($enrollment, now());
        } catch (QuizUnavailableException) {
            $message = $this->quiz->availability($enrollment->fresh(), now())->message()
                ?? "This quiz isn't available right now.";

            return redirect()->route('student.courses.show', $course)->with('status', $message)
                ->with('status_tone', 'warning');
        }

        return redirect()->route('student.quiz.attempt', $attempt);
    }

    public function show(Request $request, QuizAttempt $attempt): View|RedirectResponse
    {
        $enrollment = $this->ownEnrollment($request, $attempt);
        $this->quiz->finalizeExpired($enrollment, now());
        $attempt->refresh();

        if (! $attempt->isOpen()) {
            return redirect()->route('student.quiz.result', $attempt);
        }

        $answers = $attempt->answers()->get()->keyBy('question_id');
        $snapshot = $attempt->questions_snapshot;
        $questions = [];
        foreach ($snapshot as $i => $q) {
            $questions[] = $this->safeQuestion($q, $i + 1, $answers->get($q['id']));
        }

        return view('student.quiz.attempt', [
            'attempt' => $attempt,
            'course' => $enrollment->course,
            'questions' => $questions,
        ]);
    }

    public function save(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $enrollment = $this->ownEnrollment($request, $attempt);
        $request->validate(['answers' => ['present', 'array']]);

        $this->quiz->finalizeExpired($enrollment, now());
        $attempt->refresh();
        if (! $attempt->isOpen()) {
            // Submitted elsewhere or timed out: the page reloads and lands on the result.
            return response()->json(['saved' => false, 'closed' => true], 409);
        }

        $this->quiz->saveDraft($attempt, $request->input('answers'), now());

        return response()->json(['saved' => true]);
    }

    public function submit(Request $request, QuizAttempt $attempt): RedirectResponse
    {
        $this->ownEnrollment($request, $attempt);
        $answers = $request->input('answers');

        $this->quiz->submit($attempt, is_array($answers) ? $answers : null, now());

        return redirect()->route('student.quiz.result', $attempt);
    }

    public function result(Request $request, QuizAttempt $attempt): View|RedirectResponse
    {
        $enrollment = $this->ownEnrollment($request, $attempt);
        $this->quiz->finalizeExpired($enrollment, now());
        $attempt->refresh();
        $enrollment->refresh();

        if ($attempt->isOpen()) {
            return redirect()->route('student.quiz.attempt', $attempt);
        }

        $course = $enrollment->course;
        $mode = $course->show_answers ?? ShowAnswers::AfterPass;
        $showAnswers = $mode === ShowAnswers::AfterAttempt
            || ($mode === ShowAnswers::AfterPass && $enrollment->passed_at !== null);

        $answers = $attempt->answers()->get()->keyBy('question_id');
        $review = [];
        foreach ($attempt->questions_snapshot as $i => $q) {
            $review[] = $this->reviewQuestion($q, $i + 1, $answers->get($q['id']), $showAnswers);
        }

        $number = $enrollment->attempts()->orderBy('id')->pluck('id')->search($attempt->id) + 1;

        return view('student.quiz.result', [
            'attempt' => $attempt,
            'course' => $course,
            'number' => $number,
            'review' => $review,
            'showAnswers' => $showAnswers,
            'hiddenReason' => $showAnswers ? null : ($mode === ShowAnswers::Never
                ? "Correct answers aren't shown for this quiz."
                : 'Correct answers are shown once you pass.'),
            'availability' => $this->quiz->availability($enrollment, now()),
        ]);
    }

    /** The attempt's enrollment when it belongs to the signed-in student; a 404 otherwise. */
    private function ownEnrollment(Request $request, QuizAttempt $attempt): Enrollment
    {
        $enrollment = $attempt->enrollment()->with('course')->firstOrFail();
        abort_unless($enrollment->user_id === $request->user()->id, 404);
        // Also a 404 once the course goes back to draft.
        Enrollment::forStudentOrFail($request->user(), $enrollment->course);

        return $enrollment;
    }

    /**
     * What the attempt page may show for one snapshot question. Built field by field so that
     * correct flags, accepted answers, tolerances and explanations can never reach the page.
     *
     * @param  array<string, mixed>  $q
     * @return array<string, mixed>
     */
    private function safeQuestion(array $q, int $number, $answer): array
    {
        $view = [
            'id' => (int) $q['id'],
            'number' => $number,
            'type' => $q['type'],
            'text' => (string) $q['text'],
            'marks' => (int) $q['marks'],
            'multiple' => $q['type'] === 'mcq' && (bool) $q['allow_multiple'],
            'options' => [],
            'segments' => [],
            'blankCount' => 0,
            'selected' => array_map('intval', $answer?->selected_option_ids ?? []),
            'texts' => $answer?->text_answers ?? [],
        ];

        if ($q['type'] === 'fill_blank') {
            $view['segments'] = preg_split('/_{3,}/', $view['text']);
            $view['blankCount'] = max(count($view['segments']) - 1, count($q['blanks'] ?? []));
            // Blanks the text does not mark (should not happen) still get an input, at the end.
            $view['segments'] = array_pad($view['segments'], $view['blankCount'] + 1, '');
        } else {
            $view['options'] = array_map(fn (array $o) => ['id' => (int) $o['id'], 'text' => (string) $o['text']], $q['options']);
        }

        return $view;
    }

    /**
     * One question on the result page. The answer fields are filled only when answers may be shown.
     *
     * @param  array<string, mixed>  $q
     * @return array<string, mixed>
     */
    private function reviewQuestion(array $q, int $number, $answer, bool $showAnswers): array
    {
        $view = [
            'number' => $number,
            'type' => $q['type'],
            'text' => (string) $q['text'],
            'segments' => $q['type'] === 'fill_blank' ? preg_split('/_{3,}/', (string) $q['text']) : [],
            'marks' => (int) $q['marks'],
            'awarded' => (int) ($answer?->marks_awarded ?? 0),
            'correct' => (bool) ($answer?->is_correct ?? false),
            'options' => [],
            'blanks' => [],
            'explanation' => null,
        ];

        if (! $showAnswers) {
            return $view;
        }

        if ($q['type'] === 'fill_blank') {
            $given = $answer?->text_answers ?? [];
            foreach ($q['blanks'] as $i => $accepted) {
                $view['blanks'][] = ['given' => trim((string) ($given[$i] ?? '')), 'accepted' => $accepted];
            }
        } else {
            $chosen = array_map('intval', $answer?->selected_option_ids ?? []);
            foreach ($q['options'] as $o) {
                $view['options'][] = [
                    'text' => (string) $o['text'],
                    'isRight' => (bool) $o['correct'],
                    'chosen' => in_array((int) $o['id'], $chosen, true),
                ];
            }
        }
        $view['explanation'] = filled($q['explanation'] ?? null) ? (string) $q['explanation'] : null;

        return $view;
    }
}
