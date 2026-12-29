<?php

namespace App\Services\Certificates;

use App\Models\Certificate;
use App\Models\CertificateTemplateVersion;
use App\Models\TemplateAsset;
use App\Support\Certificates\PrincipalSignature;
use Illuminate\Support\Facades\Storage;

/**
 * Inputs for an x-certificate-canvas thumbnail of an issued certificate outside the staff
 * area (the student's own list and the public verification page). Images come from the
 * private disk as data URIs, so no asset route or storage path reaches the page.
 */
class CertificateThumbnail
{
    /** @var array<int, array<int, string>> data URIs per template version id */
    private array $assetCache = [];

    /**
     * The version's background and image/signature assets as PNG data URIs, keyed by asset id.
     * Missing files are left out (the canvas then draws nothing for them).
     *
     * @return array<int, string>
     */
    public function assetUrls(CertificateTemplateVersion $version): array
    {
        if (isset($this->assetCache[$version->id])) {
            return $this->assetCache[$version->id];
        }

        $ids = collect($version->elements ?? [])
            ->filter(fn ($el) => is_array($el) && in_array($el['type'] ?? null, ['image', 'signature'], true))
            ->pluck('asset_id')
            ->push($version->background_asset_id)
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();

        $urls = [];
        if ($ids->isNotEmpty()) {
            $disk = Storage::disk(CertificateIssuer::DISK);
            foreach (TemplateAsset::query()->whereIn('id', $ids)->get() as $asset) {
                if ($disk->exists($asset->path)) {
                    // Assets are always re-encoded to PNG on upload.
                    $urls[$asset->id] = 'data:image/png;base64,'.base64_encode((string) $disk->get($asset->path));
                }
            }
        }

        return $this->assetCache[$version->id] = $urls;
    }

    /**
     * assetUrls() of the certificate's version plus, under 'principal', the Principal's
     * signature the certificate was issued with (data_snapshot). A certificate issued before
     * the snapshot existed falls back to the current Principal.
     *
     * @return array<int|string, string>
     */
    public function certificateAssetUrls(Certificate $certificate): array
    {
        $version = $certificate->templateVersion;
        if ($version === null) {
            return [];
        }
        $urls = $this->assetUrls($version);
        if (PrincipalSignature::usedBy($version->elements ?? [])) {
            $snapshot = $certificate->data_snapshot ?? [];
            $bytes = array_key_exists('principal_signature_path', $snapshot)
                ? PrincipalSignature::bytesAt((string) $snapshot['principal_signature_path'])
                : PrincipalSignature::bytes();
            if ($bytes !== null) {
                $urls['principal'] = 'data:image/png;base64,'.base64_encode($bytes);
            }
        }

        return $urls;
    }

    /**
     * The Principal's name and title as issued (data_snapshot), or null for a certificate
     * issued before the snapshot existed (the canvas then shows the current Principal).
     *
     * @return array{name: string, title: string}|null
     */
    public function principal(Certificate $certificate): ?array
    {
        $snapshot = $certificate->data_snapshot ?? [];
        if (! array_key_exists('principal_name', $snapshot)) {
            return null;
        }

        return ['name' => (string) $snapshot['principal_name'], 'title' => (string) ($snapshot['principal_title'] ?? '')];
    }

    /** The real verification QR code as a PNG data URI. */
    public function qrUrl(Certificate $certificate): string
    {
        return 'data:image/png;base64,'.base64_encode(QrImage::png($this->verifyUrl($certificate)));
    }

    public function verifyUrl(Certificate $certificate): string
    {
        return url('/verify/'.$certificate->verify_code);
    }

    /**
     * Snapshot values for a public thumbnail: the email is dropped and the roll number and
     * home department are blanked even when the template prints them.
     *
     * @return array<string, string>
     */
    public function publicValues(Certificate $certificate): array
    {
        $values = $this->values($certificate);
        unset($values['student_email']);

        return array_replace($values, ['roll_number' => '', 'student_department' => '']);
    }

    /**
     * The snapshot values, with the certificate number taken from the record.
     *
     * @return array<string, string>
     */
    public function values(Certificate $certificate): array
    {
        // The Principal snapshot is read through principal() and certificateAssetUrls(), never shown as a value.
        $values = array_diff_key($certificate->data_snapshot ?? [], array_flip(PrincipalSignature::SNAPSHOT_KEYS));

        return array_replace(
            array_map(fn ($v) => (string) $v, $values),
            ['certificate_number' => $certificate->number],
        );
    }
}
