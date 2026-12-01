<?php

namespace Database\Factories;

use App\Enums\SeriesType;
use App\Models\Series;
use App\Models\Universe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Series>
 */
class SeriesFactory extends Factory
{
    public function definition(): array
    {
        return [
            'universe_id' => Universe::factory(),
            'title' => fake()->unique()->words(3, true),
            'short_title' => strtoupper(fake()->lexify('???')),
            'type' => SeriesType::Series,
            'year_start' => fake()->numberBetween(1966, 2020),
            'year_end' => null,
            'description' => null,
            'sort' => 0,
            'is_visible' => true,
        ];
    }
}
