<?php

namespace App\Services\Video;

use DateInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class YouTubeVideoMetadata implements VideoMetadata
{
    public function lookup(string $videoId): VideoInfo
    {
        return $this->oembed($videoId, withDuration: true);
    }

    public function status(string $videoId): VideoInfo
    {
        return $this->oembed($videoId, withDuration: false);
    }

    private function oembed(string $videoId, bool $withDuration): VideoInfo
    {
        try {
            $response = Http::timeout(8)->get('https://www.youtube.com/oembed', [
                'url' => 'https://www.youtube.com/watch?v='.$videoId,
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            throw $this->unreachable();
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new VideoUnavailableException('This video is private. Set it to Public or Unlisted on YouTube.');
        }
        if ($response->status() === 404) {
            throw new VideoUnavailableException('Video not found. Check the link.');
        }
        if (! $response->successful()) {
            throw $this->unreachable();
        }

        return new VideoInfo(
            title: (string) $response->json('title', ''),
            thumbnailUrl: (string) $response->json('thumbnail_url', ''),
            durationSeconds: $withDuration ? $this->duration($videoId) : null,
        );
    }

    private function duration(string $videoId): ?int
    {
        $key = config('services.youtube.key');
        if (! $key) {
            return null;
        }

        try {
            $response = Http::timeout(8)->get('https://www.googleapis.com/youtube/v3/videos', [
                'part' => 'contentDetails',
                'id' => $videoId,
                'key' => $key,
            ]);
            $iso = $response->successful() ? $response->json('items.0.contentDetails.duration') : null;
            if (! is_string($iso)) {
                return null;
            }
            $i = new DateInterval($iso);

            return $i->d * 86400 + $i->h * 3600 + $i->i * 60 + $i->s;
        } catch (Throwable) {
            return null; // duration is optional; never fail the lookup over it
        }
    }

    private function unreachable(): VideoLookupException
    {
        return new VideoLookupException("Couldn't reach YouTube to check the video. Please try again.");
    }
}
