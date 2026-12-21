<?php

namespace App\Support;

use App\Support\Appearance\Appearance;
use Illuminate\Foundation\Vite;

/**
 * What the 403/404/419/429 error pages need, gathered so that it never throws: an error page
 * must render even when the database is down, the appearance tables are missing or the request
 * ran without the session middleware (/theme.css, /branding/*). The 500 and 503 pages use none
 * of this (errors/minimal.blade.php is fully static).
 */
class ErrorPage
{
    /**
     * The live look, or the built-in defaults on any failure.
     *
     * @return array{college: string, logo: ?string, themeUrl: ?string, fontsUrl: ?string}
     */
    public static function look(): array
    {
        try {
            $live = Appearance::live();
            $identity = $live['identity'];
            $logo = $identity['logo_light'] ?? $identity['logo_dark'] ?? null;

            return [
                'college' => (string) $identity['college_name'],
                // The card is white, so the light-surface logo first.
                'logo' => is_string($logo) ? route('branding.show', $logo) : null,
                'themeUrl' => Appearance::themeUrl(),
                'fontsUrl' => Appearance::fontsUrl(),
            ];
        } catch (\Throwable $e) {
            return [
                'college' => (string) config('app.name'),
                'logo' => null,
                'themeUrl' => null,
                'fontsUrl' => null,
            ];
        }
    }

    /** The dashboard for a signed-in user, else the home page. */
    public static function homeUrl(): string
    {
        return self::signedIn() ? route('dashboard') : url('/');
    }

    public static function signedIn(): bool
    {
        try {
            return auth()->check();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The Vite tags for the app stylesheet, or null when they can't be built (no manifest),
     * in which case the page falls back to the inline styles.
     */
    public static function viteTags(): ?string
    {
        try {
            return app(Vite::class)(['resources/css/app.css'])->toHtml();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
