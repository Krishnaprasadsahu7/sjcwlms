<?php

namespace App\Services\Quiz;

use RuntimeException;

class QuizUnavailableException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("The quiz cannot be started: {$reason}.");
    }
}
