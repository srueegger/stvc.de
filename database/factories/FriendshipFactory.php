<?php

namespace Database\Factories;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Friendship>
 */
class FriendshipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'friend_id' => User::factory(),
            'level' => 1,
            'pending_by_id' => null,
            'requested_at' => now(),
            'confirmed_at' => now(),
            'is_legacy' => false,
        ];
    }

    /** Keeps the pair in the order user_id < friend_id, whichever way it was given. */
    public function configure(): static
    {
        return $this->afterMaking(function (Friendship $friendship): void {
            if ($friendship->user_id > $friendship->friend_id) {
                [$friendship->user_id, $friendship->friend_id] = [$friendship->friend_id, $friendship->user_id];
            }
        });
    }

    /** The pair, stored in the order user_id < friend_id. */
    public function between(User $a, User $b): static
    {
        return $this->state(fn () => [
            'user_id' => min($a->id, $b->id),
            'friend_id' => max($a->id, $b->id),
        ]);
    }

    /** Level 0 is an open first request without confirmation. */
    public function level(int $level): static
    {
        return $this->state(fn () => [
            'level' => $level,
            'confirmed_at' => $level >= 1 ? now() : null,
        ]);
    }

    public function pendingBy(User $user): static
    {
        return $this->state(fn () => ['pending_by_id' => $user->id, 'requested_at' => now()]);
    }
}
