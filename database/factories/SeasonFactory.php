<?php

namespace Database\Factories;

use App\Models\Season;
use App\Models\Series;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Season>
 */
class SeasonFactory extends Factory
{
    public function definition(): array
    {
        return [
            'series_id' => Series::factory(),
            'number' => fake()->unique()->numberBetween(1, 1000),
            'title' => null,
            'description' => null,
        ];
    }
}
