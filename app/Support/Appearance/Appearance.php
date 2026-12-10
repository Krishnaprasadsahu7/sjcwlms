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
}
