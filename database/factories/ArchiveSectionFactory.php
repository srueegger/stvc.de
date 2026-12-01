<?php

namespace Database\Factories;

use App\Models\ArchiveSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArchiveSection>
 */
class ArchiveSectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'sort' => 0,
        ];
    }
}
