<?php

namespace App\Models;

use App\Enums\CourseStatus;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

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

    /** Every attempt, including those before a reset (history). */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class)->orderBy('started_at');
    }

    /**
     * Attempts that count: those started at or after attempts_reset_at, or all when the
     * enrolment was never reset. Eager-loadable and usable in withCount/whereHas.
     */
    public function currentAttempts(): HasMany
    {
        return $this->attempts()->afterReset();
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
            fn ($q) => $q->where('passed', true)->whereNotNull('submitted_at')->afterReset(),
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
}
