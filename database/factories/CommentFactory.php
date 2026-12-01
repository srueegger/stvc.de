<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\Comment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'commentable_type' => (new Article)->getMorphClass(),
            'commentable_id' => Article::factory(),
            'body' => fake()->sentence(),
        ];
    }

    public function imported(): static
    {
        return $this->state([
            'is_imported' => true,
            'legacy_nickname' => fake()->userName(),
            'legacy_user_id' => fake()->numberBetween(1, 5000),
        ]);
    }
}
