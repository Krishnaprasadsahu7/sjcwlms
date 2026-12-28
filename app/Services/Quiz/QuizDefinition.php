<?php

namespace App\Services\Quiz;

use App\Enums\ShowAnswers;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One quiz, the course's or a lesson's: its settings, its questions and which attempts count for it. */
final readonly class QuizDefinition
{
    private function __construct(public Course $course, public ?Lesson $lesson) {}

    public static function forCourse(Course $c): self
    {
        return new self($c, null);
    }

    public static function forLesson(Lesson $l): self
    {
        return new self($l->course, $l);
    }

    public function isLesson(): bool
    {
        return $this->lesson !== null;
    }

    public function questions(): HasMany
    {
        return $this->lesson?->questions() ?? $this->course->questions();
    }

    public function passPercent(): int
    {
        return $this->lesson?->quiz_pass_percent ?? $this->course->passPercent();
    }

    public function questionsPerAttempt(): ?int
    {
        return $this->lesson ? $this->lesson->quiz_questions_per_attempt : $this->number($this->course->questions_per_attempt);
    }

    public function shuffle(): bool
    {
        return (bool) ($this->lesson ? $this->lesson->quiz_shuffle : $this->course->shuffle);
    }

    public function timeLimitMinutes(): ?int
    {
        return $this->lesson ? $this->lesson->quiz_time_limit_minutes : $this->number($this->course->time_limit_minutes);
    }

    public function maxAttempts(): ?int
    {
        return $this->lesson ? $this->lesson->quiz_max_attempts : $this->number($this->course->max_attempts);
    }

    public function cooldownHours(): ?int
    {
        return $this->lesson ? $this->lesson->quiz_cooldown_hours : $this->number($this->course->cooldown_hours);
    }

    public function showAnswers(): ShowAnswers
    {
        return ($this->lesson ? $this->lesson->quiz_show_answers : $this->course->show_answers) ?? ShowAnswers::AfterPass;
    }

    /** The student's attempts that count for this quiz (after any reset). */
    public function attempts(Enrollment $e): HasMany
    {
        return $this->lesson ? $e->lessonAttempts($this->lesson) : $e->currentAttempts();
    }

    public function title(): string
    {
        return $this->lesson?->title ?? 'Course quiz';
    }

    private function number(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
