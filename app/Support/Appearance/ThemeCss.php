<?php

namespace App\Support\Appearance;

/**
 * Compiles appearance data into CSS custom properties. Only validated hex colours
 * and whitelisted font names are ever written; anything else falls back to the default.
 */
class ThemeCss
{
    public static function compile(array $appearance): string
    {
        $a = AppearanceDefaults::normalise($appearance);

        $vars = [];
        foreach (AppearanceDefaults::COLOUR_KEYS as $key => $var) {
            $vars[] = $var.': '.self::rgb($a['colours'][$key]).';';
        }
        $vars[] = '--font-sans: '.self::fontValue($a['fonts']['body']).';';
        $vars[] = '--font-display: '.self::fontValue($a['fonts']['heading']).';';

        $css = ':root{'.implode('', $vars).'}';

        // "normal" leaves the browser's base size alone, exactly as before Phase 5B.
        if ($a['fonts']['size'] !== 'normal') {
            $css .= 'html{font-size:'.AppearanceDefaults::SIZES[$a['fonts']['size']].'px}';
        }

        return $css."\n";
    }

    /** fonts.bunny.net stylesheet URL for the body and heading fonts (raw, escape when printing). */
    public static function fontsUrl(array $appearance): string
    {
        $a = AppearanceDefaults::normalise($appearance);
        $families = [AppearanceDefaults::FONTS[$a['fonts']['body']] => AppearanceDefaults::BODY_WEIGHTS];
        $heading = AppearanceDefaults::FONTS[$a['fonts']['heading']];
        $weights = array_merge($families[$heading] ?? [], AppearanceDefaults::HEADING_WEIGHTS);
        sort($weights);
        $families[$heading] = array_values(array_unique($weights));

        $parts = [];
        foreach ($families as $slug => $w) {
            $parts[] = $slug.':'.implode(',', $w);
        }

        return 'https://fonts.bunny.net/css?family='.implode('|', $parts).'&display=swap';
    }

    private static function rgb(string $hex): string
    {
        return implode(' ', array_map('hexdec', str_split(substr($hex, 1), 2)));
    }

    private static function fontValue(string $font): string
    {
        // Re-checked here so nothing but a whitelisted name is ever quoted into CSS.
        return '"'.(AppearanceDefaults::font($font) ?? 'DM Sans').'"';
    }
}
