<?php

namespace App\Enums;

enum QuestionType: string
{
    case Mcq = 'mcq';
    case FillBlank = 'fill_blank';
    case TrueFalse = 'true_false';

    public function label(): string
    {
        return match ($this) {
            self::Mcq => 'Multiple choice',
            self::FillBlank => 'Fill in the blank',
            self::TrueFalse => 'True / False',
        };
    }
}
