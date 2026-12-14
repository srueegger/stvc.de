<?php

namespace Database\Factories;

use App\Models\PointStatistic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointStatistic>
 */
class PointStatisticFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'week' => now()->format('o-\WW'),
            'month' => now()->format('Y-m'),
            'year' => (int) now()->format('Y'),
        ];
    }
}
