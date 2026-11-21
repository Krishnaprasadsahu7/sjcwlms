<?php

namespace App\Services\Quiz;

use App\Support\AnswerMatcher;

class QuizGrader
{
    /**
     * Grade one snapshot question, all-or-nothing.
     *
     * @param  array<string, mixed>  $q
     * @param  array<int|string, mixed>  $answer
     * @return array{correct: bool, marks: int}
     */
    public static function grade(array $q, array $answer): array
    {
        $correct = ($q['type'] ?? null) === 'fill_blank'
            ? self::blanksCorrect($q, $answer)
            : self::optionsCorrect($q, $answer);

        return ['correct' => $correct, 'marks' => $correct ? (int) $q['marks'] : 0];
    }

    private static function optionsCorrect(array $q, array $answer): bool
    {
        $selected = array_values(array_unique(array_map('intval', $answer)));
        sort($selected);
        if ($selected === []) {
            return false;
        }

        $multiple = ($q['type'] ?? null) === 'mcq' && ! empty($q['allow_multiple']);
        if (! $multiple && count($selected) !== 1) {
            return false;
        }

        $right = [];
        foreach ($q['options'] ?? [] as $o) {
            if (! empty($o['correct'])) {
                $right[] = (int) $o['id'];
            }
        }
        sort($right);

        return $right !== [] && $selected === $right;
    }

    private static function blanksCorrect(array $q, array $answer): bool
    {
        $blanks = $q['blanks'] ?? [];
        if ($blanks === []) {
            return false;
        }
        $tolerance = isset($q['numeric_tolerance']) ? (float) $q['numeric_tolerance'] : null;

        foreach ($blanks as $i => $accepted) {
            $given = $answer[$i] ?? null;
            if (! is_string($given) && ! is_numeric($given)) {
                return false;
            }
            if (! AnswerMatcher::matches((string) $given, $accepted, $tolerance)) {
                return false;
            }
        }

        return true;
    }
}
