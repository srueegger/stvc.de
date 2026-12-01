<?php

namespace Database\Factories;

use App\Models\Character;
use Database\Factories\Concerns\HasPublicationStates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Character>
 */
class CharacterFactory extends Factory
{
    use HasPublicationStates;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'actor_name' => fake()->name(),
            'summary' => fake()->sentence(),
            'biography_character' => '<p>'.fake()->paragraph().'</p>',
            'biography_actor' => '<p>'.fake()->paragraph().'</p>',
            'rank' => null,
            'birth_date_text' => null,
            'birth_place' => null,
            'actor_birth_date' => null,
            'actor_birth_place' => null,
            'sort' => 0,
        ];
    }
}
