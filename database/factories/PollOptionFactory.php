<?php

namespace Database\Factories;

use App\Models\Poll;
use App\Models\PollOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PollOption>
 */
class PollOptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'poll_id' => Poll::factory(),
            'label' => fake()->unique()->words(2, true),
            'position' => 0,
            'votes_count' => 0,
            'needs_majority' => false,
        ];
    }
}
