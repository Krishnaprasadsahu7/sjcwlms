<?php

namespace App\Http\Controllers;

use App\Support\Appearance\AppearanceStore;
use App\Support\Appearance\ThemeCss;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** GET /theme.css — the live version only (never the draft), cached for a year per version id. */
class ThemeCssController extends Controller
{
    public function __invoke(Request $request, AppearanceStore $store): Response
    {
        $liveId = $store->liveVersionId() ?? 0;
        $current = (string) $request->query('v', '0') === (string) $liveId;

        // Only the URL the layouts print (?v=live id) may be cached long; any other v gets
        // today's CSS but must not pin it in a cache under a key that may later mean something else.
        $cache = $current ? 'public, max-age=31536000, immutable' : 'public, max-age=60';

        return response(ThemeCss::compile($store->live()), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => $cache,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
