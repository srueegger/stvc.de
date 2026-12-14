<?php

namespace App\Community\Polls;

use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use App\Points\PointReason;
use App\Points\Points;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A confirmed member votes in a poll: one vote, counted on option and poll in one transaction with
 * the poll row locked, 5 points for it (E8). Rule violations are ValidationExceptions with a German
 * message (key `poll` for the situation, `option` for a wrong option); nothing is booked then.
 */
final class CastVote
{
    public const POINTS = 5;

    public function handle(User $user, Poll $poll, PollOption $option): PollVote
    {
        if (! $user->isVerifiedMember()) {
            $this->fail('poll', 'Bestätige zuerst deine E-Mail-Adresse, um abzustimmen.');
        }

        try {
            // Vote, counters and points are one unit: if the booking fails, no vote remains and the
            // member can try again. Lock order: poll row first, then (inside award) the member row.
            return DB::transaction(function () use ($user, $poll, $option): PollVote {
                $vote = $this->store($user, $poll, $option);

                Points::award($user, PointReason::PollVote, self::POINTS, $vote);

                return $vote;
            });
        } catch (UniqueConstraintViolationException) {
            // Backstop of the unique key (poll_id, user_id) when the check in store() was bypassed.
            $this->fail('poll', 'Du hast in dieser Umfrage schon abgestimmt.');
        }
    }

    private function store(User $user, Poll $given, PollOption $option): PollVote
    {
        // Serializes concurrent votes: everything below reads what earlier votes committed.
        $poll = Poll::query()->whereKey($given->getKey())->lockForUpdate()->first();

        if ($poll === null || ! $poll->isOpen()) {
            $this->fail('poll', 'Diese Umfrage ist beendet.');
        }

        if ($poll->thread !== null && ! $poll->thread->forum->isVisibleTo($user)) {
            $this->fail('poll', 'Diese Umfrage ist für dich nicht sichtbar.');
        }

        if ($poll->user_id === $user->id) {
            $this->fail('poll', 'Bei deiner eigenen Umfrage kannst du nicht abstimmen.');
        }

        $chosen = $poll->options()->whereKey($option->getKey())->first();

        if ($chosen === null) {
            $this->fail('option', 'Diese Antwort gehört nicht zur Umfrage.');
        }

        if ($poll->votes()->where('user_id', $user->id)->exists()) {
            $this->fail('poll', 'Du hast in dieser Umfrage schon abgestimmt.');
        }

        $vote = PollVote::query()->create([
            'poll_id' => $poll->id,
            'option_id' => $chosen->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        $chosen->increment('votes_count');
        $poll->increment('votes_count');

        return $vote;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
