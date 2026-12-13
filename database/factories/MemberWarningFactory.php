<?php

namespace Database\Factories;

use App\Models\MemberWarning;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberWarning>
 */
class MemberWarningFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'issued_by_id' => User::factory(),
            'level' => fake()->numberBetween(MemberWarning::MIN_LEVEL, MemberWarning::MAX_LEVEL),
            'reason' => fake()->sentence(),
            'is_active' => true,
            'issued_at' => now(),
        ];
    }
}
