<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The student's own certificates: the list and the PDF download. */
class CertificateController extends Controller
{
    /** Passed enrolments the list tries to issue for in one request. */
    private const HEAL_LIMIT = 10;

    public function index(Request $request, CertificateIssuer $issuer, CertificateThumbnail $thumbnail): View
    {
        $user = $request->user();

        // Heals certificates that could not be issued at pass time (no template then, or a render failure).
        $awaiting = Enrollment::query()->where('user_id', $user->id)->awaitingCertificate()
            ->orderBy('id')->limit(self::HEAL_LIMIT)->get();
        foreach ($awaiting as $enrollment) {
            $issuer->issueIfEligible($enrollment);
        }

        $certificates = Certificate::query()->where('user_id', $user->id)
            ->with(['templateVersion', 'department'])
            ->orderByRaw('revoked_at is not null')->latest('issued_at')->latest('id')
            ->get();

        $pending = Enrollment::query()->where('user_id', $user->id)->awaitingCertificate()
            ->with('course.department')->orderBy('id')->get();

        return view('student.certificates.index', compact('certificates', 'pending', 'thumbnail'));
    }

    /** The stored PDF of the student's own active certificate; 404 for anything else. */
    public function download(Request $request, Certificate $certificate): StreamedResponse
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id && ! $certificate->isRevoked(), 404);

        $disk = Storage::disk(CertificateIssuer::DISK);
        abort_unless($disk->exists($certificate->pdf_path), 404);

        return $disk->download($certificate->pdf_path, $certificate->number.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
