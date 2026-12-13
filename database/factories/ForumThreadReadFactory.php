<?php

namespace Database\Factories;

use App\Models\ForumThread;
use App\Models\ForumThreadRead;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForumThreadRead>
 */
class ForumThreadReadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'thread_id' => ForumThread::factory(),
            'last_read_at' => now(),
        ];
    }
}
