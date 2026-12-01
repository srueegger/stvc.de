<?php

namespace Database\Factories;

use App\Enums\Market;
use App\Models\Episode;
use App\Models\EpisodeViewership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EpisodeViewership>
 */
class EpisodeViewershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'episode_id' => Episode::factory(),
            'market' => Market::DE,
            'aired_on' => fake()->date(),
            'viewers' => fake()->numberBetween(500_000, 9_000_000),
            'share' => fake()->randomFloat(2, 1, 30),
        ];
    }
}
