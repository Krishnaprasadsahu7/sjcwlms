<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Decodes an uploaded image and stores a freshly encoded copy, so nothing but pixels
 * (no metadata, scripts or polyglot payloads) from the upload is kept.
 */
class ImageReencoder
{
    /** Decode the upload and store a fresh WebP copy on the public disk; returns its path. */
    public static function store(UploadedFile $file, string $dir): string
    {
        $message = 'The cover image could not be read. Upload a valid PNG, JPG or WebP file.';
        $image = self::decode((string) file_get_contents($file->getRealPath()), 'cover', $message);

        ob_start();
        $ok = imagewebp($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        if (! $ok || $bytes === '') {
            throw ValidationException::withMessages(['cover' => $message]);
        }

        $path = trim($dir, '/').'/'.Str::uuid().'.webp';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /**
     * Decode image bytes and store a fresh PNG copy (alpha kept) on the private local disk; returns its path.
     *
     * @throws ValidationException keyed by $errorKey when the bytes are not a readable image
     */
    public static function storePrivatePng(string $bytes, string $dir, string $errorKey = 'file'): string
    {
        $message = 'The image could not be read. Upload a valid PNG or JPG file.';
        $image = self::decode($bytes, $errorKey, $message);

        ob_start();
        $ok = imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        if (! $ok || $png === '') {
            throw ValidationException::withMessages([$errorKey => $message]);
        }

        $path = trim($dir, '/').'/'.Str::uuid().'.png';
        Storage::disk('local')->put($path, $png);

        return $path;
    }

    /** Largest side in pixels a decoded image may have. */
    public const MAX_SIDE = 6000;

    /** Largest pixel count a decoded image may have (25 megapixels). */
    public const MAX_PIXELS = 25_000_000;

    private static function decode(string $bytes, string $errorKey, string $message): GdImage
    {
        // The byte limit doesn't bound pixels: check the header before GD allocates the bitmap.
        $size = $bytes === '' ? false : @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$errorKey => $message]);
        }
        if ($size[0] > self::MAX_SIDE || $size[1] > self::MAX_SIDE || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$errorKey => 'This image is too large — use one under 6000 × 6000 pixels.']);
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages([$errorKey => $message]);
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }
}
