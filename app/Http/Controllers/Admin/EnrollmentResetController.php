<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Services\Quiz\QuizAttempts;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Starts a new pass cycle for an enrolment without a non-revoked certificate: open attempts
 * are submitted, lesson progress is cleared and attempts_reset_at is stamped. Past attempts
 * are kept. Everything runs under the enrollment row lock, so no attempt can be started or
 * left open across the reset (submit nests its own transaction as a savepoint).
 */
class EnrollmentResetController extends Controller
{
    public function __invoke(Enrollment $enrollment, QuizAttempts $attempts): RedirectResponse
    {
        Gate::authorize('resetEnrollment', [Certificate::class, $enrollment]);

        DB::transaction(function () use ($enrollment, $attempts) {
            $locked = Enrollment::whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();
            $hasActive = Certificate::active()->where('user_id', $locked->user_id)->where('course_id', $locked->course_id)->exists();
            if ($hasActive) {
                throw ValidationException::withMessages(['enrollment' => 'Revoke the certificate before resetting this enrolment.']);
            }

            $now = now();
            // Lesson quiz attempts too: the reset cutoff covers them.
            QuizAttempt::query()->where('enrollment_id', $locked->id)->whereNull('submitted_at')->get()
                ->each(fn ($attempt) => $attempts->submit($attempt, null, $now));

            $locked->progress()->delete();
            // Re-read: submitting may have stamped passed_at on the row.
            $locked->refresh()->update([
                'completed_lessons_at' => null,
                'passed_at' => null,
                'attempts_reset_at' => $now,
            ]);

            Audit::log('enrollment.reset', $locked, [
                'enrollment_id' => $locked->id,
                'user_id' => $locked->user_id,
                'course_id' => $locked->course_id,
            ]);
        });

        return back()->with('status', 'The enrolment was reset. The student can work through the course again.');
    }
}
