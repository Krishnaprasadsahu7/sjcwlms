<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'position' => fake()->unique()->numberBetween(1, 1000000),
            'title' => fake()->words(3, true),
            'youtube_video_id' => fake()->regexify('[A-Za-z0-9_-]{11}'),
            'video_duration_seconds' => 300,
            'video_status' => 'ok',
        ];
    }

    public function video(int $seconds = 300): static
    {
        return $this->state(fn () => [
            'youtube_video_id' => fake()->regexify('[A-Za-z0-9_-]{11}'),
            'video_duration_seconds' => $seconds,
            'video_status' => 'ok',
        ]);
    }

    public function textOnly(): static
    {
        return $this->state(fn () => [
            'youtube_video_id' => null,
            'video_duration_seconds' => null,
        ]);
    }
}
