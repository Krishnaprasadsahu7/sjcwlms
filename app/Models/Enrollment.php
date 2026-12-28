<?php

namespace App\Models;

use App\Enums\CourseStatus;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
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
        return $this->hasMany(QuizAttempt::class)->where('lesson_id', $l->id)->afterReset()
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                ->from('lesson_quiz_resets as quiz_reset')
                ->whereColumn('quiz_reset.enrollment_id', 'quiz_attempts.enrollment_id')
                ->whereColumn('quiz_reset.lesson_id', 'quiz_attempts.lesson_id')
                ->whereColumn('quiz_reset.reset_at', '>', 'quiz_attempts.started_at'))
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

    /**
     * The user's certificates for this course. Every certificate points at one of the
     * enrolment's quiz attempts, so they are reached through the attempts.
     */
    public function certificates(): HasManyThrough
    {
        return $this->hasManyThrough(Certificate::class, QuizAttempt::class, 'enrollment_id', 'quiz_attempt_id');
    }

    /** The non-revoked certificate, if any (at most one exists per user and course). */
    public function activeCertificate(): HasOneThrough
    {
        return $this->hasOneThrough(Certificate::class, QuizAttempt::class, 'enrollment_id', 'quiz_attempt_id')
            ->whereNull('certificates.revoked_at')
            ->latest('certificates.id');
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
}
