<?php

use App\Members\AnonymizeMember;
use App\Models\Friendship;
use App\Models\MemberRating;
use App\Models\PointTransaction;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use App\Points\PointReason;
use App\Points\Points;

function communityTiesMember(): User
{
    return User::factory()->create();
}

it('deleting an account removes friendships and ratings and refreshes the others', function () {
    $anna = communityTiesMember();
    $ben = communityTiesMember();
    $cleo = communityTiesMember();

    Friendship::query()->create(['user_id' => min($anna->id, $ben->id), 'friend_id' => max($anna->id, $ben->id), 'level' => 2, 'confirmed_at' => now()]);
    $ben->update(['character_points' => 500]);

    // Anna rated Cleo, Ben rated Anna, Cleo rated Ben.
    MemberRating::factory()->create(['rater_id' => $anna->id, 'rated_id' => $cleo->id, 'score' => 10]);
    MemberRating::factory()->create(['rater_id' => $ben->id, 'rated_id' => $anna->id, 'score' => 8]);
    $kept = MemberRating::factory()->create(['rater_id' => $cleo->id, 'rated_id' => $ben->id, 'score' => 6]);
    $cleo->update(['character_points' => 9000]);

    app(AnonymizeMember::class)->handle($anna);

    expect(Friendship::count())->toBe(0)
        ->and(MemberRating::query()->pluck('id')->all())->toBe([$kept->id])
        ->and($ben->fresh()->character_points)->not->toBe(500)
        ->and($cleo->fresh()->character_points)->not->toBe(9000);
});

it('its polls stay under the placeholder and its votes stay counted', function () {
    $anna = communityTiesMember();
    $ben = communityTiesMember();

    $poll = Poll::factory()->create(['user_id' => $anna->id, 'votes_count' => 2]);
    $option = PollOption::factory()->create(['poll_id' => $poll->id, 'votes_count' => 2]);
    PollVote::factory()->create(['poll_id' => $poll->id, 'option_id' => $option->id, 'user_id' => $anna->id]);
    PollVote::factory()->create(['poll_id' => $poll->id, 'option_id' => $option->id, 'user_id' => $ben->id]);
    $own = PollComment::factory()->create(['poll_id' => $poll->id, 'user_id' => $anna->id]);
    $other = PollComment::factory()->create(['poll_id' => $poll->id, 'user_id' => $ben->id]);
    Points::adjust($anna, 70, PointReason::Adjustment, null, 'Test');

    app(AnonymizeMember::class)->handle($anna);

    expect($poll->fresh()->authorLabel())->toBe(User::ANONYMIZED_NAME)
        ->and($poll->fresh()->votes_count)->toBe(2)
        ->and($option->fresh()->votes_count)->toBe(2)
        ->and(PollVote::query()->where('poll_id', $poll->id)->count())->toBe(2)
        ->and(PollVote::query()->where('user_id', $anna->id)->count())->toBe(0)
        ->and(PollVote::query()->whereNull('user_id')->whereNull('voter_name')->count())->toBe(1)
        ->and(PollComment::query()->find($own->id))->toBeNull()
        ->and(PollComment::query()->find($other->id))->not->toBeNull()
        ->and(PointTransaction::query()->where('user_id', $anna->id)->count())->toBe(1);
});
