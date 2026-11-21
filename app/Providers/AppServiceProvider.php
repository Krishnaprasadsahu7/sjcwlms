<?php

namespace App\Providers;

use App\Services\Video\VideoMetadata;
use App\Services\Video\YouTubeVideoMetadata;
use App\Support\SettingsStore;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SettingsStore::class);
        $this->app->bind(VideoMetadata::class, YouTubeVideoMetadata::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
