<?php

namespace Database\Factories;

use App\Models\Redirect;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Redirect>
 */
class RedirectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'from_path' => '/alt/'.fake()->unique()->slug().'.php',
            'to_url' => '/'.fake()->slug(),
        ];
    }
}
