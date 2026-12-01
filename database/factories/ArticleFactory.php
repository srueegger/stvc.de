<?php

namespace Database\Factories;

use App\Enums\ArticleType;
use App\Models\Article;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => ArticleType::News,
            'kicker' => null,
            'title' => fake()->unique()->sentence(4),
            'lead' => fake()->sentence(),
            'body' => '<p>'.fake()->paragraph().'</p>',
            'source_name' => null,
            'source_url' => null,
            'article_series_id' => null,
            'part_number' => null,
        ];
    }

    public function news(): static
    {
        return $this->state(['type' => ArticleType::News]);
    }

    public function review(): static
    {
        return $this->state(['type' => ArticleType::Review]);
    }

    // Preliminary: Task 5 moves this into a shared factory trait.
    public function published(?string $at = null): static
    {
        return $this->state(['status' => 'published', 'published_at' => $at ?? now()]);
    }
}
