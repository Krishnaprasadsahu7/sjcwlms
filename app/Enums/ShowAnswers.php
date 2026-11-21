<?php

namespace App\Enums;

enum ShowAnswers: string
{
    case Never = 'never';
    case AfterAttempt = 'after_attempt';
    case AfterPass = 'after_pass';

    public function label(): string
    {
        return match ($this) {
            self::Never => 'Never',
            self::AfterAttempt => 'After each attempt',
            self::AfterPass => 'After passing',
        };
    }
}
