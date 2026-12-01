<?php

namespace Database\Factories;

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use Database\Factories\Concerns\HasPublicationStates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArchivePage>
 */
class ArchivePageFactory extends Factory
{
    use HasPublicationStates;

    public function definition(): array
    {
        return [
            'archive_section_id' => ArchiveSection::factory(),
            'title' => fake()->unique()->sentence(3),
            'body' => '<p>'.fake()->paragraph().'</p>',
            'sort' => 0,
        ];
    }
}
