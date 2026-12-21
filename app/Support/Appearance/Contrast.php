<?php

namespace App\Support\Appearance;

/**
 * WCAG 2 contrast ratios for the Appearance colours. Poor contrast is a warning shown to
 * the super admin, never a block. The editor has a JavaScript copy of this (keep them alike).
 */
class Contrast
{
    /** WCAG AA for normal text. */
    public const MINIMUM = 4.5;

    /** Label => [text colour key or literal hex, background colour key]. */
    public const PAIRS = [
        'Button text on buttons' => ['primary_fg', 'primary'],
        'Header text on the header' => ['header_fg', 'header_bg'],
        'Text on the page background' => ['ink', 'page'],
        'Links on the page background' => ['link', 'page'],
        'White text on the error colour' => ['#FFFFFF', 'danger'],
    ];

    /** Contrast ratio of two #RRGGBB colours, 1 to 21, rounded to 2 decimals. */
    public static function ratio(string $hexA, string $hexB): float
    {
        return round(self::exactRatio($hexA, $hexB), 2);
    }

    private static function exactRatio(string $hexA, string $hexB): float
    {
        $a = self::luminance($hexA);
        $b = self::luminance($hexB);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /** WCAG relative luminance, 0 (black) to 1 (white). Invalid input counts as black. */
    public static function luminance(string $hex): float
    {
        $hex = AppearanceDefaults::hex($hex) ?? '#000000';
        $channel = function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(substr($hex, 1, 2)) + 0.7152 * $channel(substr($hex, 3, 2)) + 0.0722 * $channel(substr($hex, 5, 2));
    }

    /**
     * The checked pairs whose ratio is under 4.5.
     *
     * @param  array<string, string>  $colours  colour key => hex (missing keys use the defaults)
     * @return list<array{pair: string, ratio: float}>
     */
    public static function warnings(array $colours): array
    {
        $out = [];
        foreach (self::PAIRS as $label => [$fg, $bg]) {
            $ratio = self::exactRatio(self::colour($colours, $fg), self::colour($colours, $bg));
            if ($ratio < self::MINIMUM) {
                $out[] = ['pair' => $label, 'ratio' => round($ratio, 2)];
            }
        }

        return $out;
    }

    private static function colour(array $colours, string $key): string
    {
        if (str_starts_with($key, '#')) {
            return $key;
        }

        return AppearanceDefaults::hex($colours[$key] ?? null) ?? AppearanceDefaults::DEFAULT_COLOURS[$key];
    }
}
