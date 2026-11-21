<?php

namespace App\Support\Certificates;

use InvalidArgumentException;

/** Certificate page sizes in millimetres. */
final class PageSize
{
    /** Portrait width and height in mm. */
    public const SIZES = [
        'A4' => [210.0, 297.0],
        'Letter' => [215.9, 279.4],
    ];

    public const ORIENTATIONS = ['landscape', 'portrait'];

    /**
     * Width and height in mm for the size and orientation, e.g. ('A4', 'landscape') → [297.0, 210.0].
     *
     * @return array{0: float, 1: float}
     */
    public static function dimensions(string $size, string $orientation): array
    {
        if (! self::isValid($size, $orientation)) {
            throw new InvalidArgumentException("Unknown page size [{$size}] or orientation [{$orientation}].");
        }
        [$w, $h] = self::SIZES[$size];

        return $orientation === 'landscape' ? [$h, $w] : [$w, $h];
    }

    public static function isValid(string $size, string $orientation): bool
    {
        return isset(self::SIZES[$size]) && in_array($orientation, self::ORIENTATIONS, true);
    }
}
