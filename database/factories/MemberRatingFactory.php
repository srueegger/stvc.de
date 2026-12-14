<?php

namespace Database\Factories;

use App\Models\MemberRating;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberRating>
 */
class MemberRatingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rated_id' => User::factory(),
            'rater_id' => User::factory(),
            'rater_name' => null,
            'score' => fake()->numberBetween(1, 10),
            'opinion' => fake()->sentence(),
            'is_legacy' => false,
        ];
    }
}
