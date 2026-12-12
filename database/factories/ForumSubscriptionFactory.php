<?php

namespace Database\Factories;

use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForumSubscription>
 */
class ForumSubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'thread_id' => ForumThread::factory(),
            'notify_by_email' => false,
        ];
    }
}
