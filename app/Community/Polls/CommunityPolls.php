<?php

namespace App\Community\Polls;

use App\Forum\Moderation\ModerationLog;
use App\Models\Poll;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Community polls (no thread): a member asks one every 7 days; the newest one is the current poll,
 * older ones are archived. The author changes or deletes a poll only while nobody has voted; admins
 * and global moderators delete any poll (soft delete, logged). Rule violations are ValidationExceptions
 * with a German message (key `poll`; the form fields use the keys of PollRules::clean()).
 */
final class CommunityPolls
{
    /** When the member may ask the next poll, or null if one may be asked now (deleted polls do not count). */
    public function nextAllowedAt(User $user): ?CarbonInterface
    {
        $latest = Poll::query()->whereNull('thread_id')->where('user_id', $user->id)->max('created_at');

        if ($latest === null) {
            return null;
        }

        $next = Carbon::parse($latest)->addDays(PollRules::COMMUNITY_INTERVAL_DAYS);

        return $next->isFuture() ? $next : null;
    }

    /**
     * @param  array<int|string, mixed>  $options
     *
     * @throws ValidationException
     */
    public function create(User $author, string $question, array $options, bool $votersPublic): Poll
    {
        $data = PollRules::clean($question, $options, null, PollRules::OPTIONS_COMMUNITY);

        return DB::transaction(function () use ($author, $data, $votersPublic): Poll {
            // Two submissions at once: the member row serializes them.
            User::query()->whereKey($author->id)->lockForUpdate()->first();

            if (! $author->isVerifiedMember()) {
                $this->fail('Bestätige zuerst deine E-Mail-Adresse, um eine Umfrage zu stellen.');
            }

            $next = $this->nextAllowedAt($author);

            if ($next !== null) {
                $this->fail('Du kannst nur eine Umfrage pro Woche stellen. Deine nächste Umfrage ab '.$this->when($next).'.');
            }

            $poll = Poll::query()->create([
                'user_id' => $author->id,
                'title' => $data['question'],
                'voters_public' => $votersPublic,
            ]);

            $this->storeOptions($poll, $data['options']);

            return $poll;
        });
    }

    /**
     * @param  array<int|string, mixed>  $options
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function update(User $by, Poll $poll, string $question, array $options, bool $votersPublic): Poll
    {
        $data = PollRules::clean($question, $options, null, PollRules::OPTIONS_COMMUNITY);

        return DB::transaction(function () use ($by, $poll, $data, $votersPublic): Poll {
            $locked = $this->lock($poll);

            $this->authorizeAuthor($by, $locked, 'update', 'Die Umfrage hat schon Stimmen und lässt sich nicht mehr ändern.');

            $locked->update(['title' => $data['question'], 'voters_public' => $votersPublic]);
            $locked->options()->delete();
            $this->storeOptions($locked, $data['options']);

            return $locked;
        });
    }

    /**
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function delete(User $by, Poll $poll): void
    {
        $locked = DB::transaction(function () use ($by, $poll): Poll {
            $locked = $this->lock($poll);

            $this->authorizeAuthor($by, $locked, 'delete', 'Die Umfrage hat schon Stimmen und lässt sich nicht mehr löschen.');

            $locked->delete();

            return $locked;
        });

        // Only the use of moderator rights is logged, never the question.
        if ($locked->user_id !== $by->id) {
            ModerationLog::record($by, 'poll-deleted', $locked, ['poll_id' => $locked->id, 'user_id' => $locked->user_id]);
        }
    }

    /** The poll row, locked: votes lock the same row, so "no votes yet" cannot change while we decide. */
    private function lock(Poll $poll): Poll
    {
        $locked = Poll::query()->whereKey($poll->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            $this->fail('Diese Umfrage gibt es nicht mehr.');
        }

        return $locked;
    }

    /** Policy check; a vote that came in since the form was opened gets its own message instead of a 403. */
    private function authorizeAuthor(User $by, Poll $locked, string $ability, string $votedMessage): void
    {
        if (Gate::forUser($by)->allows($ability, $locked)) {
            return;
        }

        if ($locked->user_id === $by->id && $locked->votes()->exists()) {
            $this->fail($votedMessage);
        }

        throw new AuthorizationException;
    }

    /** @param  list<string>  $labels */
    private function storeOptions(Poll $poll, array $labels): void
    {
        foreach ($labels as $position => $label) {
            $poll->options()->create(['label' => $label, 'position' => $position]);
        }
    }

    /** "21. Dezember 2026, 14:30 Uhr" */
    public function when(CarbonInterface $time): string
    {
        return $time->copy()->locale('de')->isoFormat('D. MMMM YYYY, HH:mm').' Uhr';
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['poll' => $message]);
    }
}
