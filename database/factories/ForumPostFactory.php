<?php

namespace Database\Factories;

use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForumPost>
 */
class ForumPostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'thread_id' => ForumThread::factory(),
            'author_id' => User::factory(),
            'body' => '<p>'.fake()->paragraph().'</p>',
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_hidden' => true]);
    }

    /** A post without account, e.g. by a deleted legacy member. */
    public function guest(?string $name = null): static
    {
        return $this->state(fn () => [
            'author_id' => null,
            'author_name' => $name ?? fake()->userName(),
        ]);
    }
}
