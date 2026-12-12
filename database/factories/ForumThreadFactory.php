<?php

namespace Database\Factories;

use App\Models\Forum;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForumThread>
 */
class ForumThreadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'forum_id' => Forum::factory(),
            'title' => fake()->sentence(4),
            'author_id' => User::factory(),
        ];
    }
}
