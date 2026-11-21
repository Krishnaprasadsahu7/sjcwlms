<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\GradeBand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradeBand>
 */
class GradeBandFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'min_percent' => fake()->unique()->numberBetween(0, 100),
            'label' => strtoupper(fake()->randomLetter()),
        ];
    }
}
