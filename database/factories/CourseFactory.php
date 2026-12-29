<?php

namespace Database\Factories;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'title' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'status' => CourseStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => CourseStatus::Published]);
    }

    /** Start and end dates as `Y-m-d`; a course has none unless this is used. */
    public function dated(string $start, string $end): static
    {
        return $this->state(fn () => ['starts_on' => $start, 'ends_on' => $end]);
    }
}
