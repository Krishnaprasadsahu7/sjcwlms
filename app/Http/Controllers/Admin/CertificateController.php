<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateNotReissuableException;
use App\Services\Certificates\CertificateThumbnail;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Issued certificates for staff: the list, the detail page, the PDF, revoke and reissue. */
class CertificateController extends Controller
{
    /** Passed enrolments without a certificate healed per list page load. */
    private const HEAL_LIMIT = 5;

    /** Certificates of the courses the user can see, scoped like the learners pages. */
    public function index(Request $request, CertificateIssuer $issuer): View
    {
        Gate::authorize('viewAny', Course::class);
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'course' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,revoked'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $courses = Course::query()->visibleTo($user);
        $department = $user->department;
        if ($user->isSuperAdmin()) {
            $department = isset($filters['department_id']) ? Department::find($filters['department_id']) : null;
            if ($department) {
                $courses->where('department_id', $department->id);
            }
        }

        $this->heal($courses, $issuer);

        $inScope = fn (Builder $q, string $column) => $q->whereIn($column, $courses->clone()->select('courses.id'));
        $certificates = $inScope(Certificate::query(), 'certificates.course_id');
        $stats = [
            'issued' => $certificates->clone()->count(),
            'active' => $certificates->clone()->active()->count(),
            'revoked' => $certificates->clone()->whereNotNull('revoked_at')->count(),
            'pending' => $inScope(Enrollment::query(), 'enrollments.course_id')->awaitingCertificate()->count(),
        ];

        $search = trim((string) ($filters['q'] ?? ''));
        $rows = $certificates->clone()
            ->with(['user.department', 'course'])
            ->when($search !== '', function (Builder $q) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn (Builder $w) => $w->where('number', 'like', $like)
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)));
            })
            ->when($filters['course'] ?? null, fn (Builder $q, $id) => $q->where('course_id', (int) $id))
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $q) => $q->active())
            ->when(($filters['status'] ?? null) === 'revoked', fn (Builder $q) => $q->whereNotNull('revoked_at'))
            ->latest('issued_at')->latest('id')
            ->paginate(25)->withQueryString();

        return view('admin.certificates.index', [
            'rows' => $rows,
            'stats' => $stats,
            'filters' => ['q' => $search, 'course' => $filters['course'] ?? null, 'status' => $filters['status'] ?? null],
            'courses' => $courses->clone()->orderBy('title')->get(['id', 'title']),
            'department' => $department,
            'departments' => $user->isSuperAdmin() ? Department::orderBy('name')->get() : collect(),
        ]);
    }

    public function show(Request $request, Certificate $certificate, CertificateThumbnail $thumbnail): View
    {
        Gate::authorize('view', $certificate);
        $certificate->load(['user.department', 'course.department', 'templateVersion', 'replacedBy']);

        $replaces = Certificate::where('replaced_by_id', $certificate->id)->first();
        $enrollment = Enrollment::where('user_id', $certificate->user_id)->where('course_id', $certificate->course_id)->first();
        $hasActive = Certificate::active()->where('user_id', $certificate->user_id)->where('course_id', $certificate->course_id)->exists();
        $canReset = $enrollment !== null && $certificate->isRevoked() && ! $hasActive
            && $request->user()->can('resetEnrollment', [Certificate::class, $enrollment]);

        return view('admin.certificates.show', compact('certificate', 'thumbnail', 'replaces', 'enrollment', 'canReset'));
    }

    /** The stored PDF, for anyone who may view the certificate (revoked ones included). */
    public function download(Certificate $certificate): StreamedResponse
    {
        Gate::authorize('view', $certificate);

        $disk = Storage::disk(CertificateIssuer::DISK);
        abort_unless($disk->exists($certificate->pdf_path), 404);

        return $disk->download($certificate->pdf_path, $certificate->number.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Revoke for good, with a reason. A revoked certificate is never revoked again. */
    public function revoke(Request $request, Certificate $certificate): RedirectResponse
    {
        Gate::authorize('revoke', $certificate);
        $reason = trim($request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason']);

        DB::transaction(function () use ($certificate, $reason) {
            $locked = Certificate::whereKey($certificate->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->isRevoked()) {
                throw ValidationException::withMessages(['certificate' => 'This certificate is already revoked.']);
            }
            $locked->update(['revoked_at' => now(), 'revoke_reason' => $reason]);
            Audit::log('certificate.revoked', $locked, [
                'certificate_id' => $locked->id,
                'number' => $locked->number,
                'reason' => $reason,
            ]);
        });

        return redirect()->route('admin.certificates.show', $certificate)
            ->with('status', 'Certificate '.$certificate->number.' was revoked.');
    }

    /** Replace with a new number and the student's current details; the issuer audits it. */
    public function reissue(Request $request, Certificate $certificate, CertificateIssuer $issuer): RedirectResponse
    {
        Gate::authorize('reissue', $certificate);

        try {
            $new = $issuer->reissue($certificate, $request->user());
        } catch (CertificateNotReissuableException $ex) {
            return back()->withErrors(['certificate' => $ex->getMessage()]);
        } catch (Throwable $ex) {
            Log::warning('Certificate could not be reissued.', ['certificate_id' => $certificate->id, 'exception' => $ex::class]);

            return back()->withErrors(['certificate' => 'The certificate could not be reissued. Please try again.']);
        }

        return redirect()->route('admin.certificates.show', $new)
            ->with('status', 'Reissued as '.$new->number.'. '.$certificate->number.' now shows as revoked.');
    }

    /**
     * Issue certificates that could not be issued at pass time, for at most HEAL_LIMIT
     * awaiting enrolments of the courses in scope. Stops at the first real failure
     * (a course with a template that still could not issue).
     *
     * @param  Builder<Course>  $courses
     */
    private function heal(Builder $courses, CertificateIssuer $issuer): void
    {
        $candidates = Enrollment::query()
            ->whereIn('enrollments.course_id', $courses->clone()->select('courses.id'))
            ->awaitingCertificate()
            ->with('course')
            ->orderBy('id')
            ->limit(self::HEAL_LIMIT)
            ->get();

        foreach ($candidates as $enrollment) {
            if ($issuer->issueIfEligible($enrollment) === null
                && $enrollment->course->effectiveTemplate()?->latestVersion()->exists() === true) {
                break;
            }
        }
    }
}
