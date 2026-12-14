<?php

namespace Database\Factories;

use App\Models\Poll;
use App\Models\PollComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PollComment>
 */
class PollCommentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'poll_id' => Poll::factory(),
            'user_id' => User::factory(),
            'author_name' => null,
            'body' => fake()->sentence(),
            'is_legacy' => false,
        ];
    }
}
