<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * The Content-Security-Policy header and its per-request nonce.
 *
 * 'unsafe-eval' is needed by Alpine's standard build (expressions in x-data/x-on);
 * 'unsafe-inline' in style-src covers style="" attributes and the theme <style>.
 * Inline scripts must carry the nonce; inline event handlers are not allowed at all.
 */
class ContentSecurityPolicy
{
    public const MODES = ['enforce', 'report', 'off'];

    private const REQUEST_ATTRIBUTE = 'csp-nonce';

    /** The nonce of the current request (created on first use: 128 random bits, base64). */
    public static function nonce(): string
    {
        $request = request();
        $nonce = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (! is_string($nonce) || $nonce === '') {
            $nonce = base64_encode(random_bytes(16));
            $request->attributes->set(self::REQUEST_ATTRIBUTE, $nonce);
        }

        return $nonce;
    }

    /** One of enforce | report | off (anything else counts as enforce). */
    public static function mode(): string
    {
        $mode = strtolower(trim((string) config('lms.csp', 'enforce')));

        return in_array($mode, self::MODES, true) ? $mode : 'enforce';
    }

    public static function headerName(string $mode): ?string
    {
        return match ($mode) {
            'enforce' => 'Content-Security-Policy',
            'report' => 'Content-Security-Policy-Report-Only',
            default => null,
        };
    }

    public static function header(string $nonce): string
    {
        $hot = self::hotOrigins();
        $script = array_merge(["'self'", "'nonce-{$nonce}'", "'unsafe-eval'", 'https://www.youtube.com', 'https://s.ytimg.com'], $hot);
        $style = array_merge(["'self'", "'unsafe-inline'", 'https://fonts.bunny.net'], $hot);
        $connect = array_merge(["'self'"], $hot);

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            "font-src 'self' data: https://fonts.bunny.net",
            "img-src 'self' data: blob: https://i.ytimg.com",
            "frame-src 'self' blob: https://www.youtube.com https://www.youtube-nocookie.com",
            'connect-src '.implode(' ', $connect),
            "media-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }

    /** The Vite dev server origins (http and ws), only while `npm run dev` is running. */
    private static function hotOrigins(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }
        $origin = rtrim(trim((string) @file_get_contents(Vite::hotFile())), '/');
        if (! preg_match('#^https?://[^/\s]+$#', $origin)) {
            return [];
        }

        return [$origin, preg_replace('#^http#', 'ws', $origin)];
    }
}
