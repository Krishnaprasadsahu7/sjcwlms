<?php

namespace App\Http\Controllers;

use App\Support\Appearance\AppearanceStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** GET /theme.css — the live version only (never the draft), cached for a year per version id + content hash. */
class ThemeCssController extends Controller
{
    public function __invoke(Request $request, AppearanceStore $store): Response
    {
        $v = $request->query('v');
        $h = $request->query('h');
        $current = is_string($v) && is_string($h)
            && $v === (string) ($store->liveVersionId() ?? 0)
            && hash_equals($store->liveCssHash(), $h);

        // Only the URL the layouts print (?v=live id&h=content hash) may be cached long; any other
        // (or malformed) v/h gets today's CSS but must not pin it under a key that may later mean something else.
        $cache = $current ? 'public, max-age=31536000, immutable' : 'public, max-age=60';

        return response($store->liveCss(), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => $cache,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
