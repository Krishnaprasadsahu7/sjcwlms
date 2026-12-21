<?php

namespace App\Providers;

use App\Services\Video\VideoMetadata;
use App\Services\Video\YouTubeVideoMetadata;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SettingsStore::class);
        $this->app->scoped(AppearanceStore::class);
        $this->app->bind(VideoMetadata::class, YouTubeVideoMetadata::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // migrate:fresh, migrate:refresh, migrate:reset and db:wipe refuse to run on a live database.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Lesson player heartbeats: one every few seconds is plenty; this stops floods.
        RateLimiter::for('heartbeat', fn (Request $r) => Limit::perMinute(30)->by($r->user()->id));

        // Quiz autosave: every 20 s plus debounced saves on change. The client retries a 429 and keeps its answers.
        RateLimiter::for('quiz-save', fn (Request $r) => Limit::perMinute(30)->by($r->user()->id));

        // Public certificate verification: stops number guessing; a friendly page when exceeded.
        RateLimiter::for('verify', fn (Request $r) => Limit::perMinute(30)->by($r->ip())
            ->response(fn (Request $request, array $headers) => response()->view('verify.throttled', [], 429, $headers)));

        // --- Production: proxy trust and public URLs (Phase 6 Task 1) ---
        self::configureProxies();
        self::configureUrls();
        // --- end production ---
    }

    /**
     * Believes X-Forwarded-* only from the proxies in config('lms.trusted_proxies')
     * (TRUSTED_PROXIES); with none set, $request->ip() is always the connecting address.
     */
    public static function configureProxies(): void
    {
        $proxies = config('lms.trusted_proxies');

        if ($proxies === null || $proxies === [] || $proxies === '') {
            TrustProxies::flushState();

            return;
        }

        TrustProxies::at($proxies);
        TrustProxies::withHeaders(
            Request::HEADER_X_FORWARDED_FOR |
            Request::HEADER_X_FORWARDED_HOST |
            Request::HEADER_X_FORWARDED_PORT |
            Request::HEADER_X_FORWARDED_PROTO |
            Request::HEADER_X_FORWARDED_AWS_ELB
        );
    }

    /**
     * With an https APP_URL, every generated link (pages, emails, queued jobs, certificate
     * QR codes) uses https and APP_URL as its root, subfolder included, never /public.
     */
    public static function configureUrls(): void
    {
        $url = (string) config('app.url');

        if (! str_starts_with($url, 'https://')) {
            return;
        }

        URL::forceScheme('https');
        URL::forceRootUrl(rtrim($url, '/'));
    }
}
