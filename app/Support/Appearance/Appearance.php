<?php

namespace App\Support\Appearance;

/**
 * Static access to the live appearance for views and mail (same pattern as App\Support\Settings).
 * Layouts call Appearance::shown(), Appearance::themeCssInline() / themeUrl() and Appearance::fontsUrl().
 * shown() is the live appearance, except while Appearance::preview() renders a super admin's
 * draft preview; mail and /theme.css always use live().
 */
class Appearance
{
    public static function live(): array
    {
        return app(AppearanceStore::class)->live();
    }

    /** What pages render with: the previewed draft inside Appearance::preview(), else the live appearance. */
    public static function shown(): array
    {
        return app(AppearanceStore::class)->previewing() ?? self::live();
    }

    /**
     * Renders $render with $appearance (the draft) as shown(); always switches back afterwards.
     *
     * @template T
     *
     * @param  \Closure(): T  $render
     * @return T
     */
    public static function preview(array $appearance, \Closure $render): mixed
    {
        return app(AppearanceStore::class)->withPreview($appearance, $render);
    }

    /**
     * The previewed appearance's CSS for an inline <style> in place of the /theme.css link,
     * or null outside a preview. ThemeCss only writes validated hex triplets and whitelisted
     * font names; "<" is stripped as well, so the text can never close the style element.
     */
    public static function themeCssInline(): ?string
    {
        $previewing = app(AppearanceStore::class)->previewing();

        return $previewing === null ? null : str_replace('<', '', ThemeCss::compile($previewing));
    }

    /**
     * The college name to show: shown()'s (the live name, or the previewed draft's). With nothing
     * published the defaults take it from the college_name setting, which publish keeps in sync.
     */
    public static function collegeName(): string
    {
        return (string) self::shown()['identity']['college_name'];
    }

    /** The short name for narrow screens, falling back to the college name. */
    public static function shortName(?array $appearance = null): string
    {
        $identity = ($appearance ?? self::shown())['identity'];
        $short = trim((string) ($identity['short_name'] ?? ''));

        return $short !== '' ? $short : (string) $identity['college_name'];
    }

    /**
     * Whether the header colours differ from the defaults. With the defaults the headers keep
     * today's grey icon and hover classes exactly; with custom colours those follow header_fg,
     * so a dark header stays readable.
     */
    public static function customHeader(?array $appearance = null): bool
    {
        $colours = ($appearance ?? self::shown())['colours'];

        return strcasecmp($colours['header_bg'], AppearanceDefaults::DEFAULT_COLOURS['header_bg']) !== 0
            || strcasecmp($colours['header_fg'], AppearanceDefaults::DEFAULT_COLOURS['header_fg']) !== 0;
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
        return ThemeCss::fontsUrl(self::shown());
    }

    /**
     * A renamable menu label (AppearanceDefaults::MENU_LABEL_KEYS), or its default when blank.
     * Pass $appearance to read another appearance array instead of shown().
     */
    public static function label(string $key, ?array $appearance = null): string
    {
        $label = trim((string) (($appearance ?? self::shown())['menu_labels'][$key] ?? ''));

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
        $a = ($appearance ?? self::shown())['announcement'] ?? [];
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
        $login = ($appearance ?? self::shown())['login'] ?? [];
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
        $f = ($appearance ?? self::shown())['footer'] ?? [];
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
