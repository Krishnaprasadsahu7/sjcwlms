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
     * `added` is false when the answer was already accepted for that blank; nothing else happens then.
     * `attempts` counts attempts whose score went up; `students_passed` counts enrollments that now pass for the first time.
     *
     * @return array{added: bool, attempts: int, students_passed: int}
     */
    public function accept(Question $q, int $blankIndex, string $answer): array
    {
        $answer = trim($answer);
        $normalized = AnswerMatcher::normalize($answer);
        if ($normalized === '') {
            return ['added' => false, 'attempts' => 0, 'students_passed' => 0];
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

        if (! $added) {
            return ['added' => false, 'attempts' => 0, 'students_passed' => 0];
        }

        $changed = 0;
        $enrollmentIds = [];
        $candidates = QuizAttempt::query()
            ->whereNotNull('submitted_at')
            ->whereHas('enrollment', fn ($e) => $e->where('course_id', $q->course_id))
            ->select(['id', 'enrollment_id']);

        foreach ($candidates->lazyById(200) as $candidate) {
            if ($this->regradeAttempt($candidate->id, $candidate->enrollment_id, (int) $q->id, $blankIndex, $answer)) {
                $changed++;
                $enrollmentIds[$candidate->enrollment_id] = true;
            }
        }

        $studentsPassed = 0;
        foreach (Enrollment::whereKey(array_keys($enrollmentIds))->get() as $enrollment) {
            if ($enrollment->passed_at !== null) {
                continue;
            }
            $this->attempts->recordPass($enrollment);
            if ($enrollment->fresh()->passed_at !== null) {
                $studentsPassed++;
            }
        }

        Audit::log('quiz.regraded', $q, [
            'question_id' => $q->id,
            'blank_index' => $blankIndex,
            'answer' => $answer,
            'attempts_changed' => $changed,
            'students_passed' => $studentsPassed,
        ]);

        return ['added' => true, 'attempts' => $changed, 'students_passed' => $studentsPassed];
    }

    /** Add the answer to one attempt's snapshot and raise its score if it now earns marks. */
    private function regradeAttempt(int $attemptId, int $enrollmentId, int $questionId, int $blankIndex, string $answer): bool
    {
        return DB::transaction(function () use ($attemptId, $enrollmentId, $questionId, $blankIndex, $answer) {
            // Same lock order as QuizAttempts::submit(): enrollment first, then attempt.
            Enrollment::whereKey($enrollmentId)->lockForUpdate()->first();
            $attempt = QuizAttempt::whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null || $attempt->submitted_at === null) {
                return false;
            }

            $snapshot = $attempt->questions_snapshot;
            $index = null;
            foreach ($snapshot as $i => $sq) {
                if ((int) $sq['id'] === $questionId) {
                    $index = $i;
                    break;
                }
            }
            if ($index === null || ($snapshot[$index]['type'] ?? null) !== 'fill_blank'
                || ! isset($snapshot[$index]['blanks'][$blankIndex])) {
                return false;
            }

            $accepted = $snapshot[$index]['blanks'][$blankIndex];
            $normalized = AnswerMatcher::normalize($answer);
            $known = collect($accepted)->contains(fn ($a) => AnswerMatcher::normalize((string) $a) === $normalized);
            if (! $known) {
                $snapshot[$index]['blanks'][$blankIndex][] = $answer;
                $attempt->questions_snapshot = $snapshot;
                $attempt->save();
            }

            $row = $attempt->answers()->where('question_id', $questionId)->first();
            if ($row === null || $row->is_correct) {
                return false;
            }
            $result = QuizGrader::grade($snapshot[$index], $row->text_answers ?? []);
            if (! $result['correct']) {
                return false;
            }
            $row->update(['is_correct' => true, 'marks_awarded' => $result['marks'], 'regraded_at' => now()]);

            $snapshotIds = array_map(fn ($sq) => (int) $sq['id'], $snapshot);
            $obtained = (int) $attempt->answers()->whereIn('question_id', $snapshotIds)->sum('marks_awarded');
            $total = (int) array_sum(array_map(fn ($sq) => (int) $sq['marks'], $snapshot));

            $obtained = max($obtained, (int) $attempt->marks_obtained);
            $percent = $total > 0 ? intdiv($obtained * 100, $total) : 0;
            $attempt->update([
                'marks_obtained' => $obtained,
                'marks_total' => $total,
                'percent' => max($percent, (int) $attempt->percent),
                'passed' => $attempt->passed || ($total > 0 && $obtained * 100 >= $attempt->pass_percent * $total),
            ]);

            return true;
        });
    }
}
