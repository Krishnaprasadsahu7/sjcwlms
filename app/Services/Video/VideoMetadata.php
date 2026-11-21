<?php

namespace App\Services\Video;

interface VideoMetadata
{
    /** @throws VideoLookupException */
    public function lookup(string $videoId): VideoInfo;
}
