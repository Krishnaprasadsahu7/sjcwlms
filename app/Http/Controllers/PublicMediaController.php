<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Course covers and department logos from the public disk, served by GET /media/{path} so no
 * host needs `php artisan storage:link` (or symlinks at all).
 */
class PublicMediaController extends Controller
{
    /**
     * Exactly the names the app writes to the public disk: ImageReencoder::store() (UUID .webp
     * covers) and ImageReencoder::storePublicLogo() (UUID .png logos) and, for logos not yet converted by
     * lms:reencode-logos, the old 40-character random name with the image type's extension. Nothing else on the disk can be named.
     */
    public const PATH_PATTERN = '(?:courses/covers/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.webp|departments/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.png|departments/[A-Za-z0-9]{40}\.(?:png|jpe?g|webp))';

    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __invoke(string $path): StreamedResponse
    {
        abort_unless(preg_match('#^'.self::PATH_PATTERN.'$#D', $path) === 1, 404);
        abort_unless(Storage::disk('public')->fileExists($path), 404);

        // Every upload gets a new name (old files are deleted on replace), so a name never changes content.
        return Storage::disk('public')->response($path, basename($path), [
            'Content-Type' => self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
