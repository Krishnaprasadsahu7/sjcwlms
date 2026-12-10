<?php

namespace App\Support\Appearance;

/**
 * Static access to the live appearance for views and mail (same pattern as App\Support\Settings).
 * Layouts call Appearance::live(), Appearance::themeUrl() and Appearance::fontsUrl().
 */
class Appearance
{
    public static function live(): array
    {
        return app(AppearanceStore::class)->live();
    }

    public static function liveVersionId(): ?int
    {
        return app(AppearanceStore::class)->liveVersionId();
    }

    /**
     * /theme.css?v={live version id, 0 when nothing is published}&h={hash of the compiled CSS}.
     * v changes on every publish; h also changes when a deploy changes the defaults or the compiler.
     */
    public static function themeUrl(): string
    {
        $store = app(AppearanceStore::class);

        return route('theme.css', ['v' => $store->liveVersionId() ?? 0, 'h' => $store->liveCssHash()]);
    }

    public static function fontsUrl(): string
    {
        return ThemeCss::fontsUrl(self::live());
    }

    /**
     * A renamable menu label (AppearanceDefaults::MENU_LABEL_KEYS), or its default when blank.
     * Pass $appearance to read another appearance array (the preview) instead of the live one.
     */
    public static function label(string $key, ?array $appearance = null): string
    {
        $label = trim((string) (($appearance ?? self::live())['menu_labels'][$key] ?? ''));

        return $label !== '' ? $label : (AppearanceDefaults::MENU_LABEL_KEYS[$key] ?? $key);
    }

    /**
     * The announcement bar to show, or null: it must be enabled, have text, and its end date
     * (if any) must not have passed in config('lms.schedule_timezone'); the end date itself is shown.
     *
     * @return array{text: string, colour: string, fg: string}|null
     */
    public static function announcement(?array $appearance = null): ?array
    {
        $a = ($appearance ?? self::live())['announcement'] ?? [];
        $text = trim((string) ($a['text'] ?? ''));
        if (empty($a['enabled']) || $text === '') {
            return null;
        }
        $endsAt = $a['ends_at'] ?? null;
        if (is_string($endsAt) && $endsAt !== '' && now(config('lms.schedule_timezone'))->toDateString() > $endsAt) {
            return null;
        }
        $colour = AppearanceDefaults::hex($a['colour'] ?? null) ?? AppearanceDefaults::DEFAULT_COLOURS['primary'];

        return ['text' => $text, 'colour' => $colour, 'fg' => self::textOn($colour)];
    }

    /**
     * The custom login/landing background, or null for the built-in look.
     * style is a ready CSS declaration (a validated hex or a /branding URL only);
     * dark says whether text on it should be light.
     *
     * @return array{style: string, image: ?string, dark: bool}|null
     */
    public static function background(?array $appearance = null): ?array
    {
        $login = ($appearance ?? self::live())['login'] ?? [];
        $image = $login['background_image'] ?? null;
        if (($login['background_type'] ?? null) === 'image' && is_string($image) && preg_match('/^[0-9a-f-]{36}\.png$/D', $image)) {
            $url = route('branding.show', $image);

            return ['style' => "background-image: url('{$url}')", 'image' => $url, 'dark' => true];
        }
        $colour = AppearanceDefaults::hex($login['background_colour'] ?? null);
        if ($colour !== null) {
            return ['style' => "background-color: {$colour}", 'image' => null, 'dark' => self::textOn($colour) === '#FFFFFF'];
        }

        return null;
    }

    /** Whether the footer has anything beyond the name, Verify link and copyright. */
    public static function footerHasDetails(?array $appearance = null): bool
    {
        $f = ($appearance ?? self::live())['footer'] ?? [];
        foreach (['text', 'contact_email', 'contact_phone', 'address'] as $k) {
            if (trim((string) ($f[$k] ?? '')) !== '') {
                return true;
            }
        }

        return ! empty($f['links']) || array_filter((array) ($f['social'] ?? []), fn ($url) => is_string($url) && $url !== '') !== [];
    }

    /** White or the default ink colour, whichever reads better on $hex. */
    public static function textOn(string $hex): string
    {
        $ink = AppearanceDefaults::DEFAULT_COLOURS['ink'];

        return Contrast::ratio('#FFFFFF', $hex) >= Contrast::ratio($ink, $hex) ? '#FFFFFF' : $ink;
    }
}
