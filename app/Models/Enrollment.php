<?php

namespace App\Models;

use App\Enums\CourseStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'enrolled_at',
        'completed_lessons_at',
        'passed_at',
        'attempts_reset_at',
    ];

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'completed_lessons_at' => 'datetime',
            'passed_at' => 'datetime',
            'attempts_reset_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /** Every course quiz attempt, including those before a reset (history). Lesson quizzes are apart. */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class)->whereNull('lesson_id')->orderBy('started_at');
    }

    /**
     * Attempts that count: those started at or after attempts_reset_at, or all when the
     * enrolment was never reset. Eager-loadable and usable in withCount/whereHas.
     */
    public function currentAttempts(): HasMany
    {
        return $this->attempts()->afterReset();
    }

    /**
     * The attempts on one lesson's quiz that count: after both the enrolment reset and any
     * reset of that lesson quiz for this student.
     */
    public function lessonAttempts(Lesson $l): HasMany
    {
        return $this->hasMany(QuizAttempt::class)->where('lesson_id', $l->id)->afterReset()->afterLessonReset()
            ->orderBy('started_at');
    }

    /** The earliest passing attempt since the last reset (the score of record). */
    public function firstPassingAttempt(): ?QuizAttempt
    {
        return $this->currentAttempts()->where('passed', true)->whereNotNull('submitted_at')
            ->reorder('submitted_at')->orderBy('id')->first();
    }

    /** Eager-loadable first passing attempt (same ordering and reset cutoff as firstPassingAttempt()). */
    public function passingAttempt(): HasOne
    {
        return $this->hasOne(QuizAttempt::class)->ofMany(
            ['submitted_at' => 'min', 'id' => 'min'],
            fn ($q) => $q->whereNull('lesson_id')->where('passed', true)->whereNotNull('submitted_at')->afterReset(),
        );
    }

    /** The user's certificates for this course, with or without a final quiz attempt. */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /** The non-revoked certificate, if any (at most one exists per user and course). */
    public function activeCertificate(): HasOne
    {
        return $this->hasOne(Certificate::class)->whereNull('certificates.revoked_at')->latest('certificates.id');
    }

    public function progressFor(Lesson $lesson): ?LessonProgress
    {
        return $this->progress()->where('lesson_id', $lesson->id)->first();
    }

    public function completedLessonCount(): int
    {
        return $this->progress()->whereNotNull('completed_at')->count();
    }

    /**
     * Passed on or before the last second of the course's end date (always, for a course without one).
     * Only a pass in time earns a certificate; the completion time counts, not when it is issued.
     */
    public function passedInTime(): bool
    {
        $endsAt = $this->course->endsAt();

        return $this->passed_at !== null && ($endsAt === null || $this->passed_at->getTimestamp() <= $endsAt->getTimestamp());
    }

    /**
     * The student's enrolment in the course, or a 404 when they are not enrolled
     * or the course is still a draft.
     */
    public static function forStudentOrFail(User $user, Course $course): self
    {
        abort_if($course->status === CourseStatus::Draft, 404);

        return static::where('user_id', $user->id)->where('course_id', $course->id)->firstOr(fn () => abort(404));
    }

    /**
     * Passed enrolments with all lessons complete and no certificate of any status in the
     * current pass cycle (since attempts_reset_at, or ever when never reset): the ones
     * CertificateIssuer::issueIfEligible may still issue for (a revoke is final until a reset).
     * Also leaves out enrolments still missing a pass on a lesson quiz the certificate needs, so the
     * heal loops (which stop at the first refusal) are not held up by them. A pre-filter only: the
     * issuer re-checks everything under its lock.
     */
    public function scopeAwaitingCertificate(Builder $query): Builder
    {
        return $query
            ->whereNotNull('enrollments.completed_lessons_at')
            ->whereNotNull('enrollments.passed_at')
            // Passed in time (passedInTime()): on or before the last second of the end date in the schedule time zone.
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('courses as dated_course')
                ->whereColumn('dated_course.id', 'enrollments.course_id')
                ->where(fn ($c) => $c->whereNull('dated_course.ends_on')
                    ->orWhereRaw('enrollments.passed_at < DATE_ADD(dated_course.ends_on, INTERVAL ? SECOND)', [self::endOfDayUtcSeconds()])))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('lessons as required_lesson')
                ->whereColumn('required_lesson.course_id', 'enrollments.course_id')
                ->where('required_lesson.quiz_required_for_certificate', true)
                ->whereExists(fn ($qq) => $qq->select(DB::raw(1))->from('questions as required_question')
                    ->whereColumn('required_question.lesson_id', 'required_lesson.id')
                    ->whereNull('required_question.deleted_at'))
                // Same cutoffs as lessonAttempts(): the enrolment reset and that lesson quiz's own reset.
                ->whereNotExists(fn ($qa) => $qa->select(DB::raw(1))->from('quiz_attempts as required_pass')
                    ->whereColumn('required_pass.enrollment_id', 'enrollments.id')
                    ->whereColumn('required_pass.lesson_id', 'required_lesson.id')
                    ->where('required_pass.passed', true)
                    ->whereNotNull('required_pass.submitted_at')
                    ->where(fn ($c) => $c->whereNull('enrollments.attempts_reset_at')
                        ->orWhereColumn('required_pass.started_at', '>=', 'enrollments.attempts_reset_at'))
                    ->whereNotExists(fn ($r) => $r->select(DB::raw(1))->from('lesson_quiz_resets as required_reset')
                        ->whereColumn('required_reset.enrollment_id', 'required_pass.enrollment_id')
                        ->whereColumn('required_reset.lesson_id', 'required_pass.lesson_id')
                        ->whereColumn('required_reset.reset_at', '>', 'required_pass.started_at'))))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('certificates')
                ->whereColumn('certificates.user_id', 'enrollments.user_id')
                ->whereColumn('certificates.course_id', 'enrollments.course_id')
                ->where(fn ($c) => $c->whereNull('enrollments.attempts_reset_at')
                    ->orWhereColumn('certificates.issued_at', '>=', 'enrollments.attempts_reset_at')));
    }

    /**
     * Seconds from 00:00 UTC on a date to the end of that date in the schedule time zone. The zone's
     * offset now is used, which is exact for a zone without daylight saving such as Asia/Kolkata.
     */
    private static function endOfDayUtcSeconds(): int
    {
        return 86400 - CarbonImmutable::now(config('lms.schedule_timezone'))->getOffset();
    }
}
