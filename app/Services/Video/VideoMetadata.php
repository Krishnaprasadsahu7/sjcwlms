<?php

namespace App\Services\Video;

interface VideoMetadata
{
    /** @throws VideoLookupException */
    public function lookup(string $videoId): VideoInfo;

    /**
     * Availability only (oEmbed, no duration call); used by the nightly re-check.
     *
     * @throws VideoLookupException
     */
    public function status(string $videoId): VideoInfo;
}
