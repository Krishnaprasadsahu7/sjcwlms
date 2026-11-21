<?php

namespace App\Models;

use App\Enums\CourseStatus;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
    ];

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'completed_lessons_at' => 'datetime',
            'passed_at' => 'datetime',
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

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class)->orderBy('started_at');
    }

    public function firstPassingAttempt(): ?QuizAttempt
    {
        return $this->attempts()->where('passed', true)->whereNotNull('submitted_at')
            ->reorder('submitted_at')->orderBy('id')->first();
    }

    /** Eager-loadable first passing attempt (same ordering as firstPassingAttempt()). */
    public function passingAttempt(): HasOne
    {
        return $this->hasOne(QuizAttempt::class)->ofMany(
            ['submitted_at' => 'min', 'id' => 'min'],
            fn ($q) => $q->where('passed', true)->whereNotNull('submitted_at'),
        );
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
