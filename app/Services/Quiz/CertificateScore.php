<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;

/**
 * The certificate score, out of 100: the lesson quizzes share 30 marks equally (each lesson with a
 * quiz earns its share in proportion to the student's best passing attempt since the last resets;
 * one not passed is left out) and the final quiz is worth 70 (its passing attempt of record).
 * When only one of the two counts, it is worth the full 100. Null when nothing counts.
 * Marks are floored to one decimal and the percent to a whole number, so nothing shows above what was earned.
 */
final readonly class CertificateScore
{
    public const LESSON_SHARE = 30;

    public const FINAL_SHARE = 70;

    /** @param  int  $tenths  the score out of 100, in tenths of a mark (765 = 76.5) */
    public function __construct(public int $tenths) {}

    public static function for(Enrollment $e, ?QuizAttempt $final): ?self
    {
        return self::fromFractions(self::lessonFractions($e), $final !== null ? self::fraction($final) : null);
    }

    /**
     * @param  array<int, float>  $lessonFractions  the share earned (0..1) on each passed lesson quiz
     * @param  ?float  $finalFraction  the share earned on the final quiz, or null when it does not count
     */
    public static function fromFractions(array $lessonFractions, ?float $finalFraction): ?self
    {
        $lessons = $lessonFractions === [] ? null : array_sum($lessonFractions) / count($lessonFractions);

        $score = match (true) {
            $lessons !== null && $finalFraction !== null => self::LESSON_SHARE * $lessons + self::FINAL_SHARE * $finalFraction,
            $lessons !== null => 100 * $lessons,
            $finalFraction !== null => 100 * $finalFraction,
            default => null,
        };

        // The small allowance stops float error (99.99999…) from losing a tenth the student earned.
        return $score === null ? null : new self(min(1000, (int) floor($score * 10 + 1e-9)));
    }

    /** "76.5", or "94" when the tenth is zero. */
    public function marks(): string
    {
        return $this->tenths % 10 === 0 ? (string) intdiv($this->tenths, 10) : intdiv($this->tenths, 10).'.'.($this->tenths % 10);
    }

    public function percent(): int
    {
        return intdiv($this->tenths, 10);
    }

    /** The share of the marks an attempt earned (0..1), or null for an attempt with no marks. */
    public static function fraction(QuizAttempt $a): ?float
    {
        return (int) $a->marks_total > 0 ? (int) $a->marks_obtained / (int) $a->marks_total : null;
    }

    /** @return array<int, float> the best share earned on each passed lesson quiz */
    private static function lessonFractions(Enrollment $e): array
    {
        $lessons = Lesson::query()->where('course_id', $e->course_id)->whereHas('questions')->get();

        $fractions = [];
        foreach ($lessons as $lesson) {
            $best = $e->lessonAttempts($lesson)->where('passed', true)->whereNotNull('submitted_at')->where('marks_total', '>', 0)
                ->get()
                ->max(fn (QuizAttempt $a) => (int) $a->marks_obtained / (int) $a->marks_total);
            if ($best !== null) {
                $fractions[] = $best;
            }
        }

        return $fractions;
    }
}
