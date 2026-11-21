<?php

namespace App\Services;

final class RecordResult
{
    public function __construct(
        public readonly int $percent,
        public readonly bool $completed,
        public readonly bool $courseCompleted,
    ) {}

    /** @return array{percent:int, completed:bool, course_completed:bool} */
    public function toArray(): array
    {
        return [
            'percent' => $this->percent,
            'completed' => $this->completed,
            'course_completed' => $this->courseCompleted,
        ];
    }
}
