<?php

namespace Database\Factories;

use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare vote row; counters are not touched (use CastVote for that).
 *
 * @extends Factory<PollVote>
 */
class PollVoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'poll_id' => Poll::factory(),
            'option_id' => fn (array $attributes) => PollOption::factory()->create(['poll_id' => $attributes['poll_id']])->id,
            'user_id' => User::factory(),
            'voter_name' => null,
            'created_at' => now(),
        ];
    }
}
