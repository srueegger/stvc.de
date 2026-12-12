<?php

namespace Database\Factories;

use App\Models\Author;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Author>
 */
class AuthorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'bio' => null,
            'user_id' => null,
            'is_public_profile' => false,
            'is_anonymized' => false,
        ];
    }

    public function publicProfile(): static
    {
        return $this->state(['is_public_profile' => true]);
    }

    public function anonymized(): static
    {
        return $this->state(['is_anonymized' => true]);
    }
}
