<?php

namespace Database\Factories;

use App\Enums\ReviewSubjectType;
use App\Models\Article;
use App\Models\ReviewSubject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReviewSubject>
 */
class ReviewSubjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'article_id' => Article::factory()->review(),
            'type' => ReviewSubjectType::Film,
            'title' => fake()->words(3, true),
            'details' => null,
            'scores' => null,
            'overall_score' => null,
        ];
    }

    public function book(): static
    {
        return $this->state(['type' => ReviewSubjectType::Book]);
    }

    public function film(): static
    {
        return $this->state(['type' => ReviewSubjectType::Film]);
    }

    public function game(): static
    {
        return $this->state(['type' => ReviewSubjectType::Game]);
    }
}
