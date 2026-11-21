<?php

namespace App\Services\Quiz;

use App\Models\QuizAttempt;
use Carbon\CarbonInterface;

final readonly class QuizAvailability
{
    /**
     * @param  ?string  $reason  one of draft, lessons_incomplete, no_questions, passed, max_attempts, cooldown
     */
    public function __construct(
        public bool $canStart,
        public ?string $reason = null,
        public ?QuizAttempt $openAttempt = null,
        public int $attemptsUsed = 0,
        public ?CarbonInterface $nextAllowedAt = null,
    ) {}
}
