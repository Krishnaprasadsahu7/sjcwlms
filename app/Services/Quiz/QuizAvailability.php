<?php

namespace App\Services\Quiz;

use App\Models\Course;
use App\Models\QuizAttempt;
use Carbon\CarbonInterface;

final readonly class QuizAvailability
{
    /**
     * @param  ?string  $reason  one of draft, not_started, ended, not_required, lessons_incomplete, lesson_quiz_required, lesson_incomplete, no_questions, passed, max_attempts, cooldown
     * @param  ?string  $gateLesson  for lesson_quiz_required: the title of the lesson whose quiz must be passed
     * @param  ?CarbonInterface  $courseDate  for not_started: the course's start date; for ended: its end date
     */
    public function __construct(
        public bool $canStart,
        public ?string $reason = null,
        public ?QuizAttempt $openAttempt = null,
        public int $attemptsUsed = 0,
        public ?CarbonInterface $nextAllowedAt = null,
        public ?string $gateLesson = null,
        public ?CarbonInterface $courseDate = null,
    ) {}

    /** Why the student cannot start, in words written for students; null when they can. */
    public function message(): ?string
    {
        return match ($this->reason) {
            null => null,
            'not_started' => Course::notStartedMessage($this->courseDate),
            'ended' => Course::endedMessage($this->courseDate),
            'not_required' => 'No final quiz: finish all lessons to complete this course.',
            'lessons_incomplete' => 'Finish all lessons to unlock the quiz.',
            'lesson_quiz_required' => 'Pass the quiz in “'.$this->gateLesson.'” to unlock the course quiz.',
            'lesson_incomplete' => 'Finish this lesson to unlock its quiz.',
            'no_questions' => "Your department hasn't added questions to this quiz yet.",
            'passed' => "You've already passed this quiz.",
            'max_attempts' => "You've used all your attempts. Contact your department.",
            'cooldown' => $this->nextAllowedAt
                ? 'You can try again on '.$this->nextAllowedAt->format('j M, H:i').'.'
                : 'You can try again soon.',
            default => "This quiz isn't available right now.",
        };
    }
}
