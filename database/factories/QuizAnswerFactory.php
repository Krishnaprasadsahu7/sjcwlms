<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizAnswer>
 */
class QuizAnswerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quiz_attempt_id' => QuizAttempt::factory(),
            'question_id' => fn () => Question::factory()->create()->id,
            'selected_option_ids' => null,
            'text_answers' => null,
            'is_correct' => null,
            'marks_awarded' => 0,
        ];
    }
}
