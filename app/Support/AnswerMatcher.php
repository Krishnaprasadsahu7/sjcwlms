<?php

namespace App\Support;

class AnswerMatcher
{
    public static function normalize(string $s): string
    {
        $s = trim($s);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        $s = preg_replace('/[.,]$/u', '', $s) ?? $s;

        return mb_strtolower($s, 'UTF-8');
    }

    /** @param array<int, string> $accepted */
    public static function matches(?string $given, array $accepted, ?float $tolerance = null): bool
    {
        $g = self::normalize((string) $given);
        if ($g === '') {
            return false;
        }

        foreach ($accepted as $answer) {
            $a = self::normalize((string) $answer);
            if ($tolerance !== null && is_numeric($g) && is_numeric($a)
                && abs((float) $g - (float) $a) <= $tolerance + 1e-9) {
                return true;
            }
            if ($g === $a) {
                return true;
            }
        }

        return false;
    }
}
