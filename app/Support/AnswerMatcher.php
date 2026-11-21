<?php

namespace App\Support;

class AnswerMatcher
{
    public static function normalize(string $s): string
    {
        $edge = '/^[\s\p{Z}]+|[\s\p{Z}]+$/u';
        $s = preg_replace($edge, '', $s) ?? $s;
        $s = preg_replace('/[\s\p{Z}]+/u', ' ', $s) ?? $s;
        $s = preg_replace('/[.,]$/u', '', $s) ?? $s;
        $s = preg_replace($edge, '', $s) ?? $s;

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
