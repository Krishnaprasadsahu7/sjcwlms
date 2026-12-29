<?php

namespace App\Support\Certificates;

use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

/**
 * The Principal's signature, set once for the whole college by a super admin (Admin →
 * Settings) and drawn by every `signature` element whose source is "principal". The image
 * is a re-encoded PNG on the private local disk; path, name and title live in one setting.
 */
final class PrincipalSignature
{
    public const KEY = 'principal_signature';

    /** Folder on the local disk. */
    public const DIR = 'principal-signature';

    public const DEFAULT_TITLE = 'Principal';

    /** @return array{path: string|null, name: string, title: string} */
    public static function get(): array
    {
        $value = Settings::get(self::KEY);
        $value = is_array($value) ? $value : [];
        $path = $value['path'] ?? null;
        $title = trim((string) ($value['title'] ?? ''));

        return [
            'path' => is_string($path) && $path !== '' ? $path : null,
            'name' => (string) ($value['name'] ?? ''),
            'title' => $title !== '' ? $title : self::DEFAULT_TITLE,
        ];
    }

    /** The stored PNG, or null when none is set or the file is missing. */
    public static function bytes(): ?string
    {
        $path = self::get()['path'];
        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $bytes = Storage::disk('local')->get($path);

        return $bytes === null || $bytes === '' ? null : $bytes;
    }

    /** The staff image route (cache-busted by the file name), or null without an image. */
    public static function url(): ?string
    {
        $path = self::get()['path'];

        return $path === null ? null : route('admin.principal-signature.show', ['v' => substr(md5($path), 0, 12)]);
    }

    /** The image as a PNG data URI (pages outside the staff area), or null. */
    public static function dataUri(): ?string
    {
        $bytes = self::bytes();

        return $bytes === null ? null : 'data:image/png;base64,'.base64_encode($bytes);
    }

    /**
     * Name, title and image URL for the designer and the templates page.
     *
     * @return array{name: string, title: string, url: string|null}
     */
    public static function forPage(): array
    {
        $p = self::get();

        return ['name' => $p['name'], 'title' => $p['title'], 'url' => self::url()];
    }
}
