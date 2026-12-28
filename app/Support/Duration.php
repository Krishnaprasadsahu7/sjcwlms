<?php

namespace App\Support;

/** Video lengths as visitors read them. */
class Duration
{
    /** A total, to the nearest minute: "45 m", "1 h", "1 h 20 m". */
    public static function total(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);
        if ($minutes < 60) {
            return $minutes.' m';
        }

        return intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' m' : '');
    }

    /** One video: "m:ss". */
    public static function clock(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
