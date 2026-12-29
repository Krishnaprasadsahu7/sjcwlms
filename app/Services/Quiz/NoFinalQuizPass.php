<?php

namespace App\Services\Quiz;

use App\Models\Enrollment;
use App\Services\Certificates\CertificateIssuer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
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

    /**
     * When the student actually finished a course passed without a final quiz: the later of the lessons
     * being complete and the first pass of each lesson quiz the certificate needs, never after passed_at.
     * passed_at alone would date a student caught up by the switch to the day it was turned off.
     */
    public function completedAt(Enrollment $e): ?CarbonInterface
    {
        if ($e->completed_lessons_at === null) {
            return $e->passed_at;
        }
        $at = $e->completed_lessons_at;
        foreach ($this->gates->certificateLessons($e) as $lesson) {
            $pass = $e->lessonAttempts($lesson)->where('passed', true)->whereNotNull('submitted_at')->min('submitted_at');
            if ($pass !== null && Carbon::parse($pass)->greaterThan($at)) {
                $at = Carbon::parse($pass);
            }
        }

        return $e->passed_at !== null && $e->passed_at->lessThan($at) ? $e->passed_at : $at;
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
