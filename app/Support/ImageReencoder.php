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
     * Longest side of a stored certificate background: A4 at 300 dpi. Larger pictures only cost
     * mPDF memory and time when the certificate is drawn.
     */
    public const BACKGROUND_MAX_SIDE = 3508;

    /** Longest side of a stored logo, signature or other certificate image. */
    public const IMAGE_MAX_SIDE = 1500;

    /**
     * Decode image bytes and store a fresh PNG copy on the private local disk; returns its path.
     *
     * mPDF reads an RGBA PNG pixel by pixel (hundreds of MB for a page-sized picture), so a
     * background is downscaled to BACKGROUND_MAX_SIDE and flattened onto white with no alpha
     * channel; any other image is downscaled to IMAGE_MAX_SIDE and keeps its alpha channel only
     * when it really has a see-through pixel.
     *
     * @throws ValidationException keyed by $errorKey when the bytes are not a readable image
     */
    public static function storePrivatePng(string $bytes, string $dir, string $errorKey = 'file', bool $background = false): string
    {
        $message = 'The image could not be read. Upload a valid PNG or JPG file.';
        $source = self::decode($bytes, $errorKey, $message);
        $image = self::fit($source, $background ? self::BACKGROUND_MAX_SIDE : self::IMAGE_MAX_SIDE, $background);

        $keepAlpha = ! $background && ! self::isJpeg($bytes) && self::hasTransparency($image);
        $png = self::encodePng($image, $keepAlpha, $errorKey, $message);

        $path = trim($dir, '/').'/'.Str::uuid().'.png';
        Storage::disk('local')->put($path, $png);

        return $path;
    }

    /** Longest side of a stored department logo. */
    public const DEPARTMENT_LOGO_MAX_SIDE = 600;

    /** Message of the error thrown when the finished logo could not be written to disk. */
    public const LOGO_SAVE_ERROR = 'The logo could not be saved. Try again.';

    /**
     * Decode image bytes and store a fresh PNG copy on the public disk under departments/;
     * returns its path. Fits in 600 px and keeps alpha only when a pixel is see-through.
     *
     * @throws ValidationException keyed $errorKey when the bytes are not a readable image or the file cannot be written
     */
    public static function storePublicLogo(string $bytes, string $errorKey = 'logo'): string
    {
        $message = 'The logo could not be read. Upload a valid PNG, JPG or WebP file.';
        $image = self::fit(self::decode($bytes, $errorKey, $message), self::DEPARTMENT_LOGO_MAX_SIDE, false);

        $keepAlpha = ! self::isJpeg($bytes) && self::hasTransparency($image);
        $png = self::encodePng($image, $keepAlpha, $errorKey, $message);

        $path = 'departments/'.Str::uuid().'.png';
        if (! Storage::disk('public')->put($path, $png)) {
            throw ValidationException::withMessages([$errorKey => self::LOGO_SAVE_ERROR]);
        }

        return $path;
    }

    /** Longest side of a stored portal logo. */
    public const BRANDING_LOGO_MAX_SIDE = 600;

    /** Width and height of a stored favicon. */
    public const FAVICON_SIDE = 64;

    /** Longest side of a stored login background or landing-page banner. */
    public const BRANDING_PICTURE_MAX_SIDE = 1920;

    /** Appearance image kinds accepted by storeBrandingPng(). */
    public const BRANDING_KINDS = ['logo_light', 'logo_dark', 'favicon', 'login_background', 'banner'];

    /**
     * Decode an Appearance image and store a fresh PNG on the private local disk under
     * branding/; returns the bare file name ({uuid}.png). Logos fit in 600 px and keep real
     * transparency; the favicon is a centre square scaled to 64x64; login backgrounds and
     * banners fit in 1920 px and are flattened onto white (RGB, no alpha).
     *
     * @throws ValidationException keyed 'file' when the upload is not a readable image
     */
    public static function storeBrandingPng(UploadedFile $file, string $kind): string
    {
        if (! in_array($kind, self::BRANDING_KINDS, true)) {
            throw new \InvalidArgumentException("Unknown branding image kind [{$kind}].");
        }

        $message = 'The image could not be read. Upload a valid PNG or JPG file.';
        $bytes = (string) file_get_contents($file->getRealPath());
        $source = self::decode($bytes, 'file', $message);

        $flatten = in_array($kind, ['login_background', 'banner'], true);
        $image = match ($kind) {
            'favicon' => self::squareCrop($source, self::FAVICON_SIDE),
            'login_background', 'banner' => self::fit($source, self::BRANDING_PICTURE_MAX_SIDE, true),
            default => self::fit($source, self::BRANDING_LOGO_MAX_SIDE, false),
        };

        $keepAlpha = ! $flatten && ! self::isJpeg($bytes) && self::hasTransparency($image);
        $png = self::encodePng($image, $keepAlpha, 'file', $message);

        $name = Str::uuid().'.png';
        Storage::disk('local')->put('branding/'.$name, $png);

        return $name;
    }

    /** The centre square of the image, scaled to $side x $side (transparency kept). The source is destroyed. */
    private static function squareCrop(GdImage $source, int $side): GdImage
    {
        [$w, $h] = [imagesx($source), imagesy($source)];
        $square = min($w, $h);

        $image = imagecreatetruecolor($side, $side);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, intdiv($w - $square, 2), intdiv($h - $square, 2), $side, $side, $square, $square);
        imagedestroy($source);

        return $image;
    }

    /** PNG bytes of the image (alpha channel only when $keepAlpha). The image is destroyed. */
    private static function encodePng(GdImage $image, bool $keepAlpha, string $errorKey, string $message): string
    {
        imagesavealpha($image, $keepAlpha);

        ob_start();
        $ok = imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        if (! $ok || $png === '') {
            throw ValidationException::withMessages([$errorKey => $message]);
        }

        return $png;
    }

    /**
     * Copy the image so its longest side is at most $maxSide, onto white when $flatten. The source
     * is destroyed. Without flattening, an image that already fits is returned as it is.
     */
    private static function fit(GdImage $source, int $maxSide, bool $flatten): GdImage
    {
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, $maxSide / max($w, $h));
        if ($scale >= 1 && ! $flatten) {
            return $source;
        }
        [$newW, $newH] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];

        $image = imagecreatetruecolor($newW, $newH);
        if ($flatten) {
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagealphablending($image, true); // composite the picture over the white
        } else {
            imagealphablending($image, false);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        }
        if ($scale >= 1) {
            imagecopy($image, $source, 0, 0, 0, 0, $w, $h);
        } else {
            imagecopyresampled($image, $source, 0, 0, 0, 0, $newW, $newH, $w, $h);
        }
        imagedestroy($source);

        return $image;
    }

    private static function isJpeg(string $bytes): bool
    {
        return str_starts_with($bytes, "\xFF\xD8\xFF");
    }

    /** Whether any pixel is not fully opaque (stops at the first one; images here are at most IMAGE_MAX_SIDE a side). */
    private static function hasTransparency(GdImage $image): bool
    {
        [$w, $h] = [imagesx($image), imagesy($image)];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if ((imagecolorat($image, $x, $y) & 0x7F000000) !== 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Largest side in pixels a decoded image may have. */
    public const MAX_SIDE = 6000;

    /**
     * Largest pixel count a decoded image may have (16 megapixels). Decoding a PNG with alpha
     * costs about 8 bytes a pixel (libpng rows plus the GD bitmap): 128 MB here, plus a 35 MB
     * downscaled background and the request itself stays inside memory_limit=256M. At the old
     * 25 megapixels the decode alone needed about 200 MB and failed at 256M.
     */
    public const MAX_PIXELS = 16_000_000;

    private static function decode(string $bytes, string $errorKey, string $message): GdImage
    {
        // The byte limit doesn't bound pixels: check the header before GD allocates the bitmap.
        $size = $bytes === '' ? false : @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$errorKey => $message]);
        }
        if ($size[0] > self::MAX_SIDE || $size[1] > self::MAX_SIDE || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$errorKey => 'This image is too large — use one at most 6000 pixels a side and 16 megapixels in all.']);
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
