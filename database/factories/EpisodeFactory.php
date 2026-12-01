<?php

namespace Database\Factories;

use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use Database\Factories\Concerns\HasPublicationStates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Episode>
 */
class EpisodeFactory extends Factory
{
    use HasPublicationStates;

    public function definition(): array
    {
        return [
            'series_id' => Series::factory(),
            'season_id' => fn (array $attributes) => Season::factory()->create(['series_id' => $attributes['series_id']])->id,
            'number_in_season' => 1,
            'number_overall' => fake()->numberBetween(1, 200),
            'title' => fake()->unique()->sentence(3),
            'original_title' => fake()->sentence(3),
            'synopsis' => fake()->paragraph(),
            'content' => '<p>'.fake()->paragraph().'</p>',
            'critique' => null,
            'verdict' => null,
            'rating' => fake()->numberBetween(2, 20) / 2,
            'director' => fake()->name(),
            'story_by' => fake()->name(),
            'written_by' => fake()->name(),
            'guest_stars' => fake()->name(),
            'aired_de' => fake()->date(),
            'aired_us' => fake()->date(),
        ];
    }
}
