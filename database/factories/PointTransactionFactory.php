<?php

namespace Database\Factories;

use App\Models\PointTransaction;
use App\Models\User;
use App\Points\PointReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointTransaction>
 */
class PointTransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reason' => PointReason::ForumPost,
            'amount' => 50,
            'base_amount' => 50,
            'happy_hour' => false,
            'counts_toward_limit' => true,
            'created_at' => now(),
        ];
    }
}
