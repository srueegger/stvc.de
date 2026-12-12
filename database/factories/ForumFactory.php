<?php

namespace Database\Factories;

use App\Forum\ForumAccess;
use App\Models\Forum;
use App\Models\ForumCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Forum>
 */
class ForumFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'category_id' => ForumCategory::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-forum',
            'position' => fake()->numberBetween(0, 20),
            'access' => ForumAccess::All,
        ];
    }

    public function access(ForumAccess $access): static
    {
        return $this->state(['access' => $access]);
    }
}
