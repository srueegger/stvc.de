<?php

namespace App\Members\Listeners;

use App\Community\Friends\Friendships;
use App\Members\Events\MemberAnonymized;
use App\Models\MemberRating;
use App\Models\PollComment;
use App\Models\PollVote;
use App\Models\User;
use App\Points\MemberStanding;

/**
 * A deleted account leaves no community ties: friendships (and their effect on the friends), given
 * and received ratings, own poll comments; poll votes stay as anonymous votes (counters unchanged).
 * Polls stay: their author shows as "Ehemaliges Mitglied" through the anonymized account. Point
 * bookings stay for the statistics. Synchronous inside the transaction of AnonymizeMember, so a
 * failure rolls the whole deletion back.
 */
final class RemoveCommunityTies
{
    public function __construct(private readonly Friendships $friendships) {}

    public function handle(MemberAnonymized $event): void
    {
        $user = $event->user;

        $this->friendships->removeAllOf($user);

        $ratedIds = MemberRating::query()->where('rater_id', $user->id)->pluck('rated_id')->unique()->all();

        MemberRating::query()->where('rater_id', $user->id)->orWhere('rated_id', $user->id)->get()->each->delete();

        User::query()->whereIn('id', $ratedIds)->get()->each(fn (User $rated) => MemberStanding::refresh($rated));

        PollComment::query()->where('user_id', $user->id)->get()->each->delete();
        PollVote::query()->where('user_id', $user->id)->update(['user_id' => null, 'voter_name' => null]);
    }
}
