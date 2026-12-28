<?php

namespace App\Models;

use App\Services\Quiz\QuizDefinition;
use Carbon\CarbonInterface;
use Database\Factories\QuizAttemptFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    /** @use HasFactory<QuizAttemptFactory> */
    use HasFactory;

    protected $fillable = [
        'enrollment_id',
        'lesson_id',
        'started_at',
        'expires_at',
        'submitted_at',
        'pass_percent',
        'questions_snapshot',
        'marks_obtained',
        'marks_total',
        'percent',
        'passed',
    ];

    protected function casts(): array
    {
        return [
            'questions_snapshot' => 'array',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'pass_percent' => 'integer',
            'marks_obtained' => 'integer',
            'marks_total' => 'integer',
            'percent' => 'integer',
            'passed' => 'boolean',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** Null for a course quiz attempt. */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** The quiz this attempt was made on. */
    public function definition(): QuizDefinition
    {
        return $this->lesson_id === null
            ? QuizDefinition::forCourse($this->enrollment->course)
            : QuizDefinition::forLesson($this->lesson);
    }

    /**
     * Correlated count for an outer quiz_attempts row: its number among the attempts its student started
     * on the same quiz (the course's, or that lesson's).
     */
    public static function studentNumberQuery(): Builder
    {
        return static::query()->from('quiz_attempts as earlier')->selectRaw('count(*)')
            ->whereColumn('earlier.enrollment_id', 'quiz_attempts.enrollment_id')
            ->whereColumn('earlier.id', '<=', 'quiz_attempts.id')
            ->where(fn (Builder $q) => $q->whereColumn('earlier.lesson_id', 'quiz_attempts.lesson_id')
                ->orWhere(fn (Builder $w) => $w->whereNull('earlier.lesson_id')->whereNull('quiz_attempts.lesson_id')));
    }

    public function numberForStudent(): int
    {
        return (int) static::query()->whereKey($this->id)->selectSub(static::studentNumberQuery(), 'number')->value('number');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    /**
     * Attempts started at or after their enrolment's attempts_reset_at (all, when never reset).
     * A correlated subquery, so it works in eager loads, withCount and whereHas.
     */
    public function scopeAfterReset(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')
            ->from('enrollments as reset_enrollment')
            ->whereColumn('reset_enrollment.id', $query->qualifyColumn('enrollment_id'))
            ->whereColumn('reset_enrollment.attempts_reset_at', '>', $query->qualifyColumn('started_at')));
    }

    /**
     * Lesson attempts started at or after their student's reset of that lesson quiz (all, when
     * never reset). Course quiz attempts always pass.
     */
    public function scopeAfterLessonReset(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')
            ->from('lesson_quiz_resets as quiz_reset')
            ->whereColumn('quiz_reset.enrollment_id', $query->qualifyColumn('enrollment_id'))
            ->whereColumn('quiz_reset.lesson_id', $query->qualifyColumn('lesson_id'))
            ->whereColumn('quiz_reset.reset_at', '>', $query->qualifyColumn('started_at')));
    }

    /** A lesson quiz reset has since discarded this attempt. */
    public function predatesLessonReset(): bool
    {
        return $this->lesson_id !== null && ! static::query()->whereKey($this->id)->afterLessonReset()->exists();
    }

    public function isOpen(): bool
    {
        return $this->submitted_at === null;
    }

    public function isExpired(CarbonInterface $now): bool
    {
        return $this->expires_at !== null && $now->greaterThan($this->expires_at);
    }
}
