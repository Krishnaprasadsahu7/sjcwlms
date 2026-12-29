<?php

namespace App\Support\Certificates;

use App\Models\CertificateTemplateVersion;
use App\Models\Department;
use App\Support\Settings;
use Illuminate\Support\Collection;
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

    /** Snapshot keys stored on an issued certificate whose version prints the Principal. */
    public const SNAPSHOT_KEYS = ['principal_name', 'principal_title', 'principal_signature_path'];

    /**
     * The Principal as printed now, for a certificate's data_snapshot, so its thumbnail and
     * verification page keep showing who signed it after the setting changes. Empty when the
     * version has no principal signature. Replaced image files are never deleted, so the
     * stored path stays readable.
     *
     * @return array<string, string>
     */
    public static function snapshotFor(CertificateTemplateVersion $version): array
    {
        if (! self::usedBy($version->elements ?? [])) {
            return [];
        }
        $p = self::get();

        return ['principal_name' => $p['name'], 'principal_title' => $p['title'], 'principal_signature_path' => (string) $p['path']];
    }

    /**
     * Whether a layout has a signature element of source "principal".
     *
     * @param  array<int, mixed>  $elements
     */
    public static function usedBy(array $elements): bool
    {
        foreach ($elements as $el) {
            if (is_array($el) && ($el['type'] ?? null) === 'signature' && ($el['source'] ?? null) === TemplateElements::SOURCE_PRINCIPAL) {
                return true;
            }
        }

        return false;
    }

    /**
     * Active departments whose default template does not print the college Principal
     * (its latest version has no principal signature), by name.
     *
     * @return Collection<int, Department>
     */
    public static function departmentsWithoutPrincipal(): Collection
    {
        return Department::query()->active()->whereNotNull('default_template_id')
            ->with('defaultTemplate.latestVersion')->orderBy('name')->get()
            ->filter(fn (Department $d) => $d->defaultTemplate !== null && ! self::usedBy($d->defaultTemplate->latestVersion?->elements ?? []))
            ->values();
    }

    /** The PNG at a stored path, or null when the path is empty or the file is missing. */
    public static function bytesAt(?string $path): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $bytes = Storage::disk('local')->get($path);

        return $bytes === null || $bytes === '' ? null : $bytes;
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
