<?php

namespace App\Http\Middleware;

use App\Support\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Adds the security headers to every response, including the routes that skip the web
 * group (/theme.css, /branding/*) and rendered error pages (it runs as global middleware).
 *
 * A header the response already set is never replaced (the appearance preview sends its
 * own X-Frame-Options). Fullscreen, autoplay, encrypted-media and picture-in-picture stay
 * allowed so the YouTube player keeps working. The Content-Security-Policy (config lms.csp:
 * enforce | report | off, see ContentSecurityPolicy) is sent on HTML responses only, with a
 * nonce made before the page renders so inline scripts and the Vite tags can carry it. HSTS is sent only over HTTPS in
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
        $csp = ContentSecurityPolicy::mode();
        $nonce = null;
        if ($csp !== 'off') {
            $nonce = ContentSecurityPolicy::nonce();
            Vite::useCspNonce($nonce);
            View::share('cspNonce', $nonce);
        }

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

        $cspName = ContentSecurityPolicy::headerName($csp);
        if ($nonce !== null && $cspName !== null && $this->isHtml($response) && ! $response->headers->has($cspName) && ! $this->isDebugErrorPage($response)) {
            $response->headers->set($cspName, ContentSecurityPolicy::header($nonce));
        }

        return $response;
    }

    /** Laravel's debug error page (APP_DEBUG=true) uses inline scripts and styles, so it is sent without a CSP. */
    private function isDebugErrorPage(Response $response): bool
    {
        return config('app.debug') === true
            && ($response->exception ?? null) instanceof \Throwable
            && $response->getStatusCode() >= 500;
    }

    private function isHtml(Response $response): bool
    {
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return false;
        }

        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }
}
