<?php

namespace Database\Factories;

use App\Models\Poll;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Poll>
 */
class PollFactory extends Factory
{
    public function definition(): array
    {
        return [
            'thread_id' => null,
            'user_id' => User::factory(),
            'author_name' => null,
            'title' => rtrim(fake()->sentence(5), '.').'?',
            'voters_public' => false,
            'closes_at' => null,
            'votes_count' => 0,
            'is_legacy' => false,
        ];
    }
}
