<?php

namespace App\Providers;

use App\Services\Video\VideoMetadata;
use App\Services\Video\YouTubeVideoMetadata;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        // Lesson player heartbeats: one every few seconds is plenty; this stops floods.
        RateLimiter::for('heartbeat', fn (Request $r) => Limit::perMinute(30)->by($r->user()->id));

        // Quiz autosave: every 20 s plus debounced saves on change. The client retries a 429 and keeps its answers.
        RateLimiter::for('quiz-save', fn (Request $r) => Limit::perMinute(30)->by($r->user()->id));

        // Public certificate verification: stops number guessing; a friendly page when exceeded.
        RateLimiter::for('verify', fn (Request $r) => Limit::perMinute(30)->by($r->ip())
            ->response(fn (Request $request, array $headers) => response()->view('verify.throttled', [], 429, $headers)));
    }
}
