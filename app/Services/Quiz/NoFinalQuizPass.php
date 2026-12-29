<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Passing a course that needs no final quiz: once the lessons are complete (completed_lessons_at,
 * which already waits for the "must pass to move on" lesson quizzes) and every lesson quiz the
 * certificate needs is passed, passed_at is stamped at that moment, once. The final quiz pass
 * (QuizAttempts::recordPass) is the only other way passed_at is set.
 */
class NoFinalQuizPass
{
    public function __construct(private readonly LessonGates $gates = new LessonGates) {}

    /**
     * Stamp passed_at when the course needs no final quiz and the student has done what it asks.
     * With $issue the certificate is issued after the outermost transaction commits (a failure is
     * logged, ids only, and left for the page heal loops). Returns whether passed_at was stamped.
     */
    public function record(Enrollment $e, bool $issue = true): bool
    {
        if ($e->passed_at !== null || $e->completed_lessons_at === null || $e->course->requiresFinalQuiz()) {
            return false;
        }

        return DB::transaction(function () use ($e, $issue) {
            $locked = Enrollment::whereKey($e->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->passed_at !== null || $locked->completed_lessons_at === null
                || $locked->course->requiresFinalQuiz() || ! $this->gates->certificateQuizzesPassed($locked)) {
                return false;
            }

            $locked->update(['passed_at' => now()]);
            $e->setRawAttributes($locked->getAttributes(), true);
            if ($issue) {
                $id = $locked->id;
                DB::afterCommit(fn () => $this->issue($id));
            }

            return true;
        });
    }

    private function issue(int $enrollmentId): void
    {
        try {
            $enrollment = Enrollment::find($enrollmentId);
            if ($enrollment !== null) {
                app(CertificateIssuer::class)->issueIfEligible($enrollment);
            }
        } catch (Throwable $ex) {
            Log::warning('Certificate issue after a pass failed.', ['enrollment_id' => $enrollmentId, 'exception' => $ex::class]);
        }
    }
}
