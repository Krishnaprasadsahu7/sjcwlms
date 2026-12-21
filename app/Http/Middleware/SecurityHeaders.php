<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the security headers to every response, including the routes that skip the web
 * group (/theme.css, /branding/*) and rendered error pages (it runs as global middleware).
 *
 * A header the response already set is never replaced (the appearance preview sends its
 * own X-Frame-Options). Fullscreen, autoplay, encrypted-media and picture-in-picture stay
 * allowed so the YouTube player keeps working. No Content-Security-Policy yet: Alpine needs
 * unsafe-eval and the layouts carry inline styles. HSTS is sent only over HTTPS in
 * production, without includeSubDomains or preload (the domain is not chosen yet).
 */
class SecurityHeaders
{
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = self::HEADERS;
        if ($request->isSecure() && app()->environment('production')) {
            $headers['Strict-Transport-Security'] = 'max-age='.(int) config('lms.hsts_max_age', 31536000);
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
