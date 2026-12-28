<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Support\AnswerMatcher;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Accepts a new typed answer for a fill-in blank and re-marks past attempts.
 * Re-grading only ever moves upward: an answer goes incorrect -> correct, an
 * attempt's marks and percent can only rise, and `passed` only goes false -> true.
 */
class QuizRegrader
{
    public function __construct(private readonly QuizAttempts $attempts) {}

    /** Accept the answer and return the number of attempts whose score went up. */
    public function acceptAnswer(Question $q, int $blankIndex, string $answer): int
    {
        return $this->accept($q, $blankIndex, $answer)['attempts'];
    }

    /**
     * `added` is false when the answer was already accepted for that blank; past attempts are
     * still re-checked then, so a re-grade that stopped part way, or an answer added in the
     * question editor, can be applied by accepting it again.
     * `attempts` counts attempts whose score went up; `students_passed` counts enrollments that now pass for the first time;
     * `skipped` counts still-wrong attempts made on an older version of the question's text, which are never changed.
     *
     * @return array{added: bool, attempts: int, students_passed: int, skipped: int}
     */
    public function accept(Question $q, int $blankIndex, string $answer): array
    {
        $answer = trim($answer);
        $normalized = AnswerMatcher::normalize($answer);
        if ($normalized === '') {
            return ['added' => false, 'attempts' => 0, 'students_passed' => 0, 'skipped' => 0];
        }

        $added = DB::transaction(function () use ($q, $blankIndex, $answer, $normalized) {
            // Serialise concurrent accepts for the same question so a duplicate cannot slip in.
            Question::whereKey($q->getKey())->lockForUpdate()->first();
            $exists = $q->blankAnswers()->where('blank_index', $blankIndex)->pluck('answer_text')
                ->contains(fn ($text) => AnswerMatcher::normalize((string) $text) === $normalized);
            if ($exists) {
                return false;
            }
            $q->blankAnswers()->create(['blank_index' => $blankIndex, 'answer_text' => $answer]);

            return true;
        });

        $liveText = (string) $q->fresh()->text;
        $changed = 0;
        $skipped = 0;
        $candidates = QuizAttempt::query()
            ->whereNotNull('submitted_at')
            // Only attempts on the question's own quiz (null = the course quiz).
            ->where('lesson_id', $q->lesson_id)
            ->whereHas('enrollment', fn ($e) => $e->where('course_id', $q->course_id))
            ->select(['id', 'enrollment_id']);

        $nowPassing = [];
        foreach ($candidates->lazyById(200) as $candidate) {
            $result = $this->regradeAttempt($candidate->id, $candidate->enrollment_id, (int) $q->id, $liveText, $blankIndex, $answer);
            match ($result) {
                'changed', 'passed' => $changed++,
                'skipped' => $skipped++,
                default => null,
            };
            if ($result === 'passed') {
                $nowPassing[$candidate->enrollment_id] = true;
            }
        }

        // A lesson attempt that now passes is handled as a lesson pass at submit: it may open the last
        // gate (course completion) or meet the last certificate requirement.
        if ($q->lesson_id !== null) {
            foreach (array_keys($nowPassing) as $enrollmentId) {
                $this->attempts->afterLessonPass($enrollmentId);
            }
        }

        // Every enrolment with a passing attempt but no pass recorded, including any a stopped run left behind.
        $studentsPassed = 0;
        // A lesson quiz never sets passed_at, so there is nothing to record for its questions.
        $unrecorded = $q->lesson_id !== null ? [] : Enrollment::query()->where('course_id', $q->course_id)->whereNull('passed_at')
            ->whereHas('currentAttempts', fn ($a) => $a->whereNotNull('submitted_at')->where('passed', true))->get();
        foreach ($unrecorded as $enrollment) {
            $this->attempts->recordPass($enrollment);
            if ($enrollment->fresh()->passed_at !== null) {
                $studentsPassed++;
            }
        }

        if ($added || $changed > 0 || $studentsPassed > 0) {
            Audit::log('quiz.regraded', $q, [
                'question_id' => $q->id,
                'blank_index' => $blankIndex,
                'answer' => $answer,
                'answer_added' => $added,
                'attempts_changed' => $changed,
                'students_passed' => $studentsPassed,
                'skipped' => $skipped,
            ]);
        }

        return ['added' => $added, 'attempts' => $changed, 'students_passed' => $studentsPassed, 'skipped' => $skipped];
    }

    /**
     * Add the answer to one attempt's snapshot and raise its score if it now earns marks.
     * Idempotent, so a retry finishes what an earlier run left. An attempt whose snapshot holds
     * different question text is left alone: its blanks may not line up with the live ones.
     *
     * @return 'passed'|'changed'|'skipped'|'unchanged' 'passed' when the attempt's score went up and it now passes for the first time
     */
    private function regradeAttempt(int $attemptId, int $enrollmentId, int $questionId, string $liveText, int $blankIndex, string $answer): string
    {
        return DB::transaction(function () use ($attemptId, $enrollmentId, $questionId, $liveText, $blankIndex, $answer) {
            // Same lock order as QuizAttempts::submit(): enrollment first, then attempt.
            Enrollment::whereKey($enrollmentId)->lockForUpdate()->first();
            $attempt = QuizAttempt::whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null || $attempt->submitted_at === null) {
                return 'unchanged';
            }

            $snapshot = $attempt->questions_snapshot;
            $index = null;
            foreach ($snapshot as $i => $sq) {
                if ((int) $sq['id'] === $questionId) {
                    $index = $i;
                    break;
                }
            }
            if ($index === null || ($snapshot[$index]['type'] ?? null) !== 'fill_blank') {
                return 'unchanged';
            }
            $row = $attempt->answers()->where('question_id', $questionId)->first();
            if ((string) ($snapshot[$index]['text'] ?? '') !== $liveText) {
                return $row !== null && ! $row->is_correct ? 'skipped' : 'unchanged';
            }
            if (! isset($snapshot[$index]['blanks'][$blankIndex])) {
                return 'unchanged';
            }

            $accepted = $snapshot[$index]['blanks'][$blankIndex];
            $normalized = AnswerMatcher::normalize($answer);
            $known = collect($accepted)->contains(fn ($a) => AnswerMatcher::normalize((string) $a) === $normalized);
            if (! $known) {
                $snapshot[$index]['blanks'][$blankIndex][] = $answer;
                $attempt->questions_snapshot = $snapshot;
                $attempt->save();
            }

            if ($row === null || $row->is_correct) {
                return 'unchanged';
            }
            $result = QuizGrader::grade($snapshot[$index], $row->text_answers ?? []);
            if (! $result['correct']) {
                return 'unchanged';
            }
            $row->update(['is_correct' => true, 'marks_awarded' => $result['marks'], 'regraded_at' => now()]);

            $snapshotIds = array_map(fn ($sq) => (int) $sq['id'], $snapshot);
            $obtained = (int) $attempt->answers()->whereIn('question_id', $snapshotIds)->sum('marks_awarded');
            $total = (int) array_sum(array_map(fn ($sq) => (int) $sq['marks'], $snapshot));

            $obtained = max($obtained, (int) $attempt->marks_obtained);
            $percent = $total > 0 ? intdiv($obtained * 100, $total) : 0;
            $wasPassed = (bool) $attempt->passed;
            $attempt->update([
                'marks_obtained' => $obtained,
                'marks_total' => $total,
                'percent' => max($percent, (int) $attempt->percent),
                'passed' => $wasPassed || ($total > 0 && $obtained * 100 >= $attempt->pass_percent * $total),
            ]);

            return ! $wasPassed && $attempt->passed ? 'passed' : 'changed';
        });
    }
}
