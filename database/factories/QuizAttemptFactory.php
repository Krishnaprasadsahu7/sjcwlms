<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizAttempt>
 */
class QuizAttemptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'started_at' => now(),
            'expires_at' => null,
            'submitted_at' => null,
            'pass_percent' => 50,
            'questions_snapshot' => [],
            'marks_obtained' => 0,
            'marks_total' => 0,
            'percent' => 0,
            'passed' => false,
        ];
    }
}
