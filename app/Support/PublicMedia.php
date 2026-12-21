<?php

namespace App\Support;

/** URL of a course cover or department logo stored on the public disk (served by /media/{path}). */
class PublicMedia
{
    public static function url(?string $path): ?string
    {
        return $path === null || $path === '' ? null : route('media.show', ['path' => $path]);
    }
}
