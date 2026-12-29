<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Certificates\CertificateThumbnail;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public certificate verification, by the number printed on the certificate or by the
 * code in its QR link. Every miss (unknown, malformed) gets the same "not found" result,
 * and a hit shows only the details printed on the certificate. A revoked certificate,
 * including a reissued one, shows as revoked without its reason or replacement.
 */
class VerifyController extends Controller
{
    private const CODE_PATTERN = '/^[A-Za-z0-9]{12}$/';

    /** Department code, year and sequence, as CertificateIssuer formats numbers. */
    private const NUMBER_PATTERN = '/^[A-Z0-9]{1,20}-\d{4}-\d{6}$/';

    public function index(Request $request, CertificateThumbnail $thumbnail): View
    {
        $raw = $request->query('number');
        $searched = is_string($raw) && trim($raw) !== '';
        $number = $searched ? strtoupper(trim($raw)) : '';

        $certificate = $searched && preg_match(self::NUMBER_PATTERN, $number) === 1
            ? Certificate::query()->where('number', $number)->first()
            : null;
        // Exact match, whatever the column collation.
        if ($certificate !== null && $certificate->number !== $number) {
            $certificate = null;
        }

        return view('verify.index', [
            'searched' => $searched,
            'number' => $searched ? mb_substr(trim($raw), 0, 40) : '',
            'result' => $searched ? $this->result($certificate, $thumbnail) : null,
        ]);
    }

    public function show(string $code, CertificateThumbnail $thumbnail): View
    {
        $certificate = preg_match(self::CODE_PATTERN, $code) === 1
            ? Certificate::query()->where('verify_code', $code)->first()
            : null;
        // Codes are case-sensitive; the column collation may not be.
        if ($certificate !== null && ! hash_equals($certificate->verify_code, $code)) {
            $certificate = null;
        }

        return view('verify.show', ['result' => $this->result($certificate, $thumbnail)]);
    }

    /**
     * The view data of a verification result: only allowlisted fields leave this method.
     *
     * @return array<string, mixed>
     */
    private function result(?Certificate $certificate, CertificateThumbnail $thumbnail): array
    {
        if ($certificate === null) {
            return ['status' => 'missing'];
        }

        $values = $thumbnail->publicValues($certificate);
        $version = $certificate->templateVersion;

        return [
            'status' => $certificate->isRevoked() ? 'revoked' : 'valid',
            'revoked_on' => $certificate->revoked_at?->copy()->setTimezone(config('certificates.timezone'))->format('j F Y'),
            'student' => $values['student_name'] ?? '',
            'course' => $values['course_title'] ?? '',
            'department' => $values['course_department'] ?? '',
            'score' => collect([$values['score_marks'] ?? '', $values['score_percent'] ?? ''])->filter()->implode(' · '),
            'issued_on' => $values['issue_date'] ?? '',
            'number' => $certificate->number,
            'version' => $version,
            'values' => $values,
            'asset_urls' => $thumbnail->certificateAssetUrls($certificate),
            'principal' => $thumbnail->principal($certificate),
            'qr_url' => $thumbnail->qrUrl($certificate),
        ];
    }
}
