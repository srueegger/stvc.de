<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(2, true),
            'body' => '<p>'.fake()->sentence().'</p>',
            'is_published' => false,
            'show_in_footer' => false,
            'sort' => 0,
        ];
    }

    public function published(): static
    {
        return $this->state(['is_published' => true]);
    }

    public function inFooter(): static
    {
        return $this->state(['show_in_footer' => true]);
    }
}
