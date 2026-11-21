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

    private static function decode(string $bytes, string $errorKey, string $message): GdImage
    {
        $image = $bytes === '' ? false : @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages([$errorKey => $message]);
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }
}
