<?php

namespace App\Services\Video;

final readonly class VideoInfo
{
    public function __construct(
        public string $title,
        public string $thumbnailUrl,
        public ?int $durationSeconds = null,
    ) {}
}
