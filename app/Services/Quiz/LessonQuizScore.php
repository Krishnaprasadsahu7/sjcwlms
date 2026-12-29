<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;

/**
 * The score of a course completed without a final quiz: for every lesson with a quiz, the
 * student's best passing attempt since the last resets (marks obtained out of marks total),
 * summed. A lesson quiz the student has not passed is left out. Null when nothing counts
 * (no lesson quizzes, or none passed): the certificate then shows no score.
 */
final readonly class LessonQuizScore
{
    public function __construct(public int $obtained, public int $total) {}

    public static function for(Enrollment $e): ?self
    {
        $lessons = Lesson::query()->where('course_id', $e->course_id)->whereHas('questions')->get();

        $obtained = 0;
        $total = 0;
        foreach ($lessons as $lesson) {
            $best = $e->lessonAttempts($lesson)->where('passed', true)->whereNotNull('submitted_at')->where('marks_total', '>', 0)
                ->get()
                // Highest share of the marks; ties go to the earliest attempt.
                ->sort(fn (QuizAttempt $a, QuizAttempt $b) => [$b->marks_obtained * $a->marks_total, $a->submitted_at->getTimestamp(), $a->id]
                    <=> [$a->marks_obtained * $b->marks_total, $b->submitted_at->getTimestamp(), $b->id])
                ->first();
            if ($best !== null) {
                $obtained += (int) $best->marks_obtained;
                $total += (int) $best->marks_total;
            }
        }

        return $total > 0 ? new self($obtained, $total) : null;
    }

    /** Floored, as attempt percents are, so a score is never shown above what was earned. */
    public function percent(): int
    {
        return intdiv($this->obtained * 100, $this->total);
    }
}
