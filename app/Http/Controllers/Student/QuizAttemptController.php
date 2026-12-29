<?php

namespace App\Http\Controllers\Student;

use App\Enums\ShowAnswers;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\Quiz\QuizUnavailableException;
use App\Support\QuizReview;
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

    /** Start or resume a lesson's quiz; a refusal goes back to the lesson with the reason. */
    public function startLesson(Request $request, Lesson $lesson): RedirectResponse
    {
        $enrollment = Enrollment::forStudentOrFail($request->user(), $lesson->course);
        $definition = QuizDefinition::forLesson($lesson);

        try {
            $attempt = $this->quiz->start($enrollment, now(), $definition);
        } catch (QuizUnavailableException) {
            $availability = $this->quiz->availability($enrollment->fresh(), now(), $definition);
            $message = $availability->message() ?? "This quiz isn't available right now.";
            // Before the start date or after the end date the lesson itself is closed: back to the course page.
            $back = in_array($availability->reason, ['not_started', 'ended'], true)
                ? route('student.courses.show', $lesson->course) : route('student.lessons.show', $lesson);

            return redirect($back)->with('status', $message)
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
        if ($enrollment->course->hasEnded()) {
            return $this->endedRedirect($enrollment);
        }
        if ($attempt->predatesLessonReset()) {
            return $this->discarded($attempt);
        }
        if ($this->notRequired($attempt, $enrollment)) {
            return $this->notRequiredRedirect($enrollment);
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
            'lesson' => $attempt->lesson,
            'questions' => $questions,
        ]);
    }

    public function save(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $enrollment = $this->ownEnrollment($request, $attempt);
        $request->validate(['answers' => ['present', 'array']]);
        if ($enrollment->course->hasEnded()) {
            // As a lock: the page stops saving and nothing is stored.
            return response()->json(['message' => Course::endedMessage($enrollment->course->ends_on)], 423);
        }

        $this->quiz->finalizeExpired($enrollment, now());
        $attempt->refresh();
        if (! $attempt->isOpen() || $attempt->predatesLessonReset() || $this->notRequired($attempt, $enrollment)) {
            // Reset, submitted elsewhere, timed out or no longer needed: the page reloads and lands where it should.
            return response()->json(['saved' => false, 'closed' => true], 409);
        }

        $this->quiz->saveDraft($attempt, $request->input('answers'), now());

        return response()->json(['saved' => true]);
    }

    public function submit(Request $request, QuizAttempt $attempt): RedirectResponse
    {
        $enrollment = $this->ownEnrollment($request, $attempt);
        if ($attempt->isOpen() && $enrollment->course->hasEnded()) {
            return $this->endedRedirect($enrollment);
        }
        if ($attempt->isOpen() && $this->notRequired($attempt, $enrollment)) {
            return $this->notRequiredRedirect($enrollment);
        }
        $answers = $request->input('answers');

        if ($this->quiz->submit($attempt, is_array($answers) ? $answers : null, now())->isOpen()) {
            return $this->discarded($attempt);
        }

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
        $quiz = $attempt->definition();
        $mode = $quiz->showAnswers();
        $passed = $quiz->isLesson()
            ? $quiz->attempts($enrollment)->where('passed', true)->whereNotNull('submitted_at')->exists()
            : $enrollment->passed_at !== null;
        $showAnswers = $mode === ShowAnswers::AfterAttempt || ($mode === ShowAnswers::AfterPass && $passed);

        $answers = $attempt->answers()->get()->keyBy('question_id');
        $review = [];
        foreach ($attempt->questions_snapshot as $i => $q) {
            $review[] = QuizReview::question($q, $i + 1, $answers->get($q['id']), $showAnswers);
        }

        return view('student.quiz.result', [
            'attempt' => $attempt,
            'course' => $course,
            'lesson' => $quiz->lesson,
            'number' => $attempt->numberForStudent(),
            'review' => $review,
            'showAnswers' => $showAnswers,
            'hiddenReason' => $showAnswers ? null : ($mode === ShowAnswers::Never
                ? "Correct answers aren't shown for this quiz."
                : 'Correct answers are shown once you pass.'),
            'availability' => $this->quiz->availability($enrollment, now(), $quiz),
        ]);
    }

    /**
     * A course quiz attempt left open when the course was switched to need no final quiz: it is
     * neither shown, saved nor submitted (it stays open, and counts again if the switch goes back on).
     * One whose time ran out is still graded by finalizeExpired, as it was answered in time.
     */
    private function notRequired(QuizAttempt $attempt, Enrollment $enrollment): bool
    {
        return $attempt->lesson_id === null && ! $enrollment->course->requiresFinalQuiz();
    }

    private function notRequiredRedirect(Enrollment $enrollment): RedirectResponse
    {
        return redirect()->route('student.courses.show', $enrollment->course)
            ->with('status', 'No final quiz: finish all lessons to complete this course.')->with('status_tone', 'warning');
    }

    /** An attempt still open after the course's end date: neither shown, saved nor submitted. */
    private function endedRedirect(Enrollment $enrollment): RedirectResponse
    {
        return redirect()->route('student.courses.show', $enrollment->course)
            ->with('status', Course::endedMessage($enrollment->course->ends_on))->with('status_tone', 'warning');
    }

    /** An open attempt that a lesson quiz reset has discarded: back to the lesson. */
    private function discarded(QuizAttempt $attempt): RedirectResponse
    {
        return redirect()->route('student.lessons.show', $attempt->lesson)
            ->with('status', 'This quiz was reset. Start a new attempt.')->with('status_tone', 'warning');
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
}
