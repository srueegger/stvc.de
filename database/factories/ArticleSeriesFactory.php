<?php

namespace Database\Factories;

use App\Models\ArticleSeries;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArticleSeries>
 */
class ArticleSeriesFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
        ];
    }
}
