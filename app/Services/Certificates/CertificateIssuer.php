<?php

namespace App\Services\Certificates;

use App\Models\Certificate;
use App\Models\CertificateSequence;
use App\Models\CertificateTemplateVersion;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Notifications\CertificateIssued;
use App\Services\Quiz\LessonGates;
use App\Support\Audit;
use App\Support\Certificates\FieldValues;
use App\Support\Certificates\PrincipalSignature;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Issues and reissues certificates. At most one certificate is issued per pass cycle
 * (since attempts_reset_at): a revoked one is not issued again until the enrolment is
 * reset. This is enforced under a lock on the enrollment row. Lock order: enrollment,
 * then certificate, then the department's sequence row.
 *
 * The PDF is rendered inside the locked transaction, after the number is taken, so
 * a render failure rolls the sequence back and never wastes a number.
 */
class CertificateIssuer
{
    public const DISK = 'local';

    private const VERIFY_CODE_LENGTH = 12;

    private const VERIFY_CODE_TRIES = 5;

    /** Snapshot fields a reissue keeps from the certificate it replaces. */
    private const KEPT_ON_REISSUE = ['score_marks', 'score_percent', 'grade', 'completion_date'];

    public function __construct(
        private readonly CertificateRenderer $renderer,
        private readonly LessonGates $gates = new LessonGates,
    ) {}

    /**
     * Issue the enrolment's certificate when it is eligible. Returns the active certificate
     * when one already exists, and null when not eligible (including when a certificate of
     * this pass cycle was revoked: a revoke is final until a reset), without a template, or
     * when issuing failed (logged with ids only). Call outside any transaction.
     */
    public function issueIfEligible(Enrollment $e, ?CarbonInterface $now = null): ?Certificate
    {
        $now ??= now();

        $active = $this->activeFor($e);
        if ($active !== null || $this->hasCertificateThisCycle($e) || ! $this->looksEligible($e)) {
            return $active;
        }

        $path = null;
        $issued = false;
        try {
            $this->ensureSequence((int) $e->course->department_id, $now);

            $certificate = DB::transaction(function () use ($e, $now, &$path, &$issued) {
                $locked = Enrollment::whereKey($e->getKey())->lockForUpdate()->first();
                if ($locked === null) {
                    return null;
                }
                // Re-checked under the lock: a concurrent request may have issued meanwhile.
                $active = $this->activeFor($locked);
                if ($active !== null || $this->hasCertificateThisCycle($locked) || ! $this->looksEligible($locked)) {
                    return $active;
                }
                // Null on a course completed without a final quiz: the score is then the lesson quizzes'.
                $attempt = $locked->firstPassingAttempt();
                $version = $this->latestVersion($locked);
                if ($version === null) {
                    return null;
                }

                $certificate = $this->create($locked, $attempt, $version, $now, [], $path);
                $issued = true;
                Audit::log('certificate.issued', $certificate, [
                    'certificate_id' => $certificate->id,
                    'number' => $certificate->number,
                    'enrollment_id' => $locked->id,
                ]);

                return $certificate;
            });
        } catch (Throwable $ex) {
            $this->discard($path);
            Log::warning('Certificate could not be issued.', [
                'enrollment_id' => $e->getKey(),
                'user_id' => $e->user_id,
                'course_id' => $e->course_id,
                'exception' => $ex::class,
            ]);

            return null;
        }

        if ($issued && $certificate !== null) {
            $this->notifyStudent($certificate, false);
        }

        return $certificate;
    }

    /**
     * Revoke $old (reason "Reissued") and issue its replacement with a new number and code,
     * the student's current details and the template's latest version, keeping the
     * original score, grade, completion date and passing attempt. Throws on failure,
     * leaving $old untouched.
     *
     * @throws CertificateNotReissuableException when $old is already revoked or there is no template
     */
    public function reissue(Certificate $old, User $actor): Certificate
    {
        $now = now();
        $path = null;

        try {
            $this->ensureSequence((int) $old->course()->value('department_id'), $now);

            $new = DB::transaction(function () use ($old, $actor, $now, &$path) {
                $enrollmentId = $old->enrollment_id ?? QuizAttempt::whereKey($old->quiz_attempt_id)->value('enrollment_id');
                $enrollment = Enrollment::whereKey($enrollmentId)->lockForUpdate()->firstOrFail();
                $locked = Certificate::whereKey($old->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->isRevoked()) {
                    throw new CertificateNotReissuableException('The certificate is already revoked.');
                }
                $version = $this->latestVersion($enrollment);
                if ($version === null) {
                    throw new CertificateNotReissuableException('The course has no certificate template.');
                }

                $keep = array_intersect_key($locked->data_snapshot ?? [], array_flip(self::KEPT_ON_REISSUE));
                $new = $this->create($enrollment, $locked->quizAttempt, $version, $now, $keep, $path);

                $locked->update(['revoked_at' => $now, 'revoke_reason' => 'Reissued', 'replaced_by_id' => $new->id]);
                Audit::log('certificate.reissued', $new, [
                    'old_certificate_id' => $locked->id,
                    'new_certificate_id' => $new->id,
                    'actor_id' => $actor->id,
                ]);

                return $new;
            });
        } catch (Throwable $ex) {
            $this->discard($path);

            throw $ex;
        }

        $this->notifyStudent($new, true);

        return $new;
    }

    /**
     * Email the student after the certificate is committed. A mail or queue failure is
     * reported but never undoes or discards an issued certificate.
     */
    private function notifyStudent(Certificate $certificate, bool $reissued): void
    {
        try {
            $certificate->user->notify(new CertificateIssued($certificate, $reissued));
        } catch (Throwable $ex) {
            report($ex);
        }
    }

    /**
     * Number, render, store and insert one certificate. Runs inside the caller's
     * transaction with the enrollment row locked; $path is set once the PDF is stored
     * so the caller can delete it if the transaction does not commit.
     *
     * @param  array<string, string>  $keep  snapshot values that override the fresh ones
     */
    private function create(Enrollment $e, ?QuizAttempt $attempt, CertificateTemplateVersion $version, CarbonInterface $now, array $keep, ?string &$path): Certificate
    {
        $course = $e->course;
        $department = $course->department;
        $year = $this->yearOf($now);

        $number = $this->nextNumber($department, $year);
        $code = $this->newVerifyCode();
        $values = array_replace(FieldValues::forEnrollment($e, $attempt, $now, $number), $keep);

        // Throws on failure, rolling back the sequence increment before anything is stored.
        $pdf = $this->renderer->render($version, $values, url('/verify/'.$code));

        $path = 'certificates/'.$year.'/'.Str::uuid().'.pdf';
        if (! Storage::disk(self::DISK)->put($path, $pdf)) {
            throw new RuntimeException('The certificate PDF could not be stored.');
        }

        return Certificate::create([
            'user_id' => $e->user_id,
            'course_id' => $course->id,
            'department_id' => $department->id,
            'template_version_id' => $version->id,
            'enrollment_id' => $e->id,
            'quiz_attempt_id' => $attempt?->id,
            'number' => $number,
            'verify_code' => $code,
            'data_snapshot' => $values + ['student_email' => (string) $e->user->email] + PrincipalSignature::snapshotFor($version),
            'pdf_path' => $path,
            'issued_at' => $now,
        ]);
    }

    /**
     * Create the department's sequence row for the year if missing, in autocommit before the
     * issuing transaction, so that transaction only ever locks an existing row (two inserts
     * racing after gap locks on a missing row would deadlock on MySQL).
     */
    private function ensureSequence(int $departmentId, CarbonInterface $now): void
    {
        CertificateSequence::insertOrIgnore([
            'department_id' => $departmentId,
            'year' => $this->yearOf($now),
            'last_value' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The next number for the department and year, taken under a lock on its sequence row. The
     * sequence is kept per department but the number carries the code, so a code once used by
     * another department may already have numbers: those are skipped.
     */
    private function nextNumber(Department $department, int $year): string
    {
        $sequence = CertificateSequence::where('department_id', $department->id)->where('year', $year)->lockForUpdate()->first()
            ?? throw new RuntimeException('The certificate sequence row is missing.');

        $next = $sequence->last_value;
        do {
            $next++;
            $number = sprintf('%s-%04d-%06d', $department->code, $year, $next);
        } while (Certificate::where('number', $number)->exists());
        $sequence->update(['last_value' => $next]);

        return $number;
    }

    /** The numbering year: the year of $now in the certificate timezone. */
    private function yearOf(CarbonInterface $now): int
    {
        return (int) $now->copy()->setTimezone(config('certificates.timezone'))->format('Y');
    }

    /** Twelve characters from [A-Za-z0-9] (Str::random uses random_bytes), unused so far. */
    private function newVerifyCode(): string
    {
        for ($i = 0; $i < self::VERIFY_CODE_TRIES; $i++) {
            $code = Str::random(self::VERIFY_CODE_LENGTH);
            if (! Certificate::where('verify_code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('No unused verify code was found.');
    }

    private function activeFor(Enrollment $e): ?Certificate
    {
        return Certificate::active()->where('user_id', $e->user_id)->where('course_id', $e->course_id)->latest('id')->first();
    }

    /**
     * Whether a certificate of any status was issued in the current pass cycle: since
     * attempts_reset_at, or ever when the enrolment was never reset.
     */
    private function hasCertificateThisCycle(Enrollment $e): bool
    {
        return Certificate::where('user_id', $e->user_id)->where('course_id', $e->course_id)
            ->when($e->attempts_reset_at !== null, fn ($q) => $q->where('issued_at', '>=', $e->attempts_reset_at))
            ->exists();
    }

    /**
     * Lessons complete, pass recorded, every lesson quiz the certificate needs passed, and a template
     * version to draw. Read live: an issued certificate is never re-checked. No final quiz attempt is
     * asked for: passed_at is only set by a final quiz pass or, on a course that needs no final quiz,
     * by NoFinalQuizPass (and a reset clears it), so a student who passed while the course needed no
     * final quiz still gets the certificate if the switch is turned back on before it was issued.
     */
    private function looksEligible(Enrollment $e): bool
    {
        return $e->completed_lessons_at !== null
            && $e->passed_at !== null
            // Passed by the end of the course's end date: the completion time counts, so a certificate
            // that could not be issued at pass time is still issued after the end.
            && $e->passedInTime()
            && $this->gates->certificateQuizzesPassed($e)
            && $this->latestVersion($e) !== null;
    }

    private function latestVersion(Enrollment $e): ?CertificateTemplateVersion
    {
        return $e->course->effectiveTemplate()?->latestVersion()->first();
    }

    private function discard(?string $path): void
    {
        if ($path === null) {
            return;
        }
        try {
            Storage::disk(self::DISK)->delete($path);
        } catch (Throwable) {
            Log::warning('An unused certificate PDF could not be deleted.', ['path' => $path]);
        }
    }
}
