<?php

namespace App\Services\Quiz;

use App\Models\Course;
use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use App\Services\WatchTracker;

/**
 * After a rule change that may release students it was holding back (a lesson quiz switch, or the
 * final quiz switch turned off): for the course's enrolments only, stamp completion where every
 * lesson is done and the gates now allow it, pass those a course without a final quiz now passes,
 * then issue up to LIMIT certificates the issuer now finds eligible. Issued certificates are untouched.
 */
class CompletionCatchUp
{
    /** Certificates issued at most per rule change; the page heal loops issue the rest. */
    public const LIMIT = 5;

    public function run(Course $course): void
    {
        $tracker = app(WatchTracker::class);
        $lessonIds = $course->lessons()->pluck('id');
        if ($lessonIds->isNotEmpty()) {
            // Pre-filter: only enrolments with every current lesson complete can be stamped.
            Enrollment::query()->where('course_id', $course->id)->whereNull('completed_lessons_at')
                ->has('progress', '>=', $lessonIds->count(), 'and', fn ($p) => $p->whereNotNull('completed_at')->whereIn('lesson_id', $lessonIds))
                ->eachById(fn (Enrollment $e) => $tracker->refreshCourseCompletion($e, issue: false));
        }
        // Both loops page by id, not by offset: each call stamps the column the query filters on.
        if (! $course->requiresFinalQuiz()) {
            Enrollment::query()->where('course_id', $course->id)->whereNotNull('completed_lessons_at')->whereNull('passed_at')
                ->eachById(fn (Enrollment $e) => $tracker->refreshCourseCompletion($e, issue: false));
        }

        // Same pattern as the page heal loops: a few per request, stopping at the first refusal;
        // those pages issue the rest, so the rules request never renders a whole backlog.
        if ($course->effectiveTemplate()?->latestVersion()->exists() !== true) {
            return;
        }
        $issuer = app(CertificateIssuer::class);
        $candidates = Enrollment::query()->where('course_id', $course->id)->awaitingCertificate()
            ->orderBy('id')->limit(self::LIMIT)->get();
        foreach ($candidates as $enrollment) {
            if ($issuer->issueIfEligible($enrollment) === null) {
                break;
            }
        }
    }
}
