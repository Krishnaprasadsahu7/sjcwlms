<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonProgress>
 */
class LessonProgressFactory extends Factory
{
    public function definition(): array
    {
        return [
            // lesson_id must come before enrollment_id: attributes resolve in order.
            'lesson_id' => Lesson::factory()->video(),
            'enrollment_id' => fn (array $attributes) => Enrollment::factory()
                ->for(Lesson::findOrFail($attributes['lesson_id'])->course)
                ->create()->id,
            'watched_seconds' => 0,
            'percent_watched' => 0,
        ];
    }
}
