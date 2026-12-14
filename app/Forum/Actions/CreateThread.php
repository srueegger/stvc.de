<?php

namespace App\Forum\Actions;

use App\Community\Polls\PollRules;
use App\Forum\Events\ForumPostCreated;
use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A verified member starts a thread: title (plain text), optional description and the first
 * post, optionally with a poll (forums with polls_allowed; created in the same transaction).
 * The author subscribes to the thread. Five new threads per hour; moderators of the forum are exempt.
 */
class CreateThread
{
    public const MAX_PER_HOUR = 5;

    public const RATE_LIMIT_MESSAGE = 'Bitte warte kurz: Du kannst höchstens fünf Themen pro Stunde eröffnen (wieder in :minutes Min.).';

    /**
     * @param  array{question: string, options: array<int|string, mixed>, majority?: mixed, voters_public?: bool}|null  $poll
     *
     * @throws ValidationException
     */
    public function handle(User $author, Forum $forum, string $title, ?string $description, ?string $body, ?array $poll = null): ForumThread
    {
        Gate::forUser($author)->authorize('createThread', $forum);

        [$title, $description] = self::titleAndDescription($title, $description);

        if ($poll !== null) {
            if (! $forum->polls_allowed) {
                throw ValidationException::withMessages(['poll' => 'In diesem Forum sind keine Umfragen erlaubt.']);
            }

            $poll = PollRules::clean($poll['question'], $poll['options'], $poll['majority'] ?? null, PollRules::OPTIONS_FORUM)
                + ['voters_public' => (bool) ($poll['voters_public'] ?? false)];
        }

        $body = PostBody::clean($body);

        $limited = ! $forum->isModeratedBy($author);
        $key = 'forum-thread:'.$author->id;

        if ($limited && RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages([
                'body' => str_replace(':minutes', (string) max(1, (int) ceil(RateLimiter::availableIn($key) / 60)), self::RATE_LIMIT_MESSAGE),
            ]);
        }

        [$thread, $post] = DB::transaction(function () use ($author, $forum, $title, $description, $body, $poll): array {
            $thread = ForumThread::query()->create([
                'forum_id' => $forum->id,
                'title' => $title,
                'description' => $description,
                'author_id' => $author->id,
            ]);

            $post = $thread->posts()->create(['author_id' => $author->id, 'body' => $body]);

            if ($poll !== null) {
                self::createPoll($author, $thread, $poll);
            }

            self::subscribe($author, $thread);
            ForumCounters::thread($thread);
            ForumCounters::forum($forum);

            return [$thread, $post];
        });

        if ($limited) {
            RateLimiter::hit($key, 3600);
        }

        event(new ForumPostCreated($post));

        return $thread;
    }

    /** @param  array{question: string, options: list<string>, majority: int|null, voters_public: bool}  $data */
    private static function createPoll(User $author, ForumThread $thread, array $data): void
    {
        $poll = Poll::query()->create([
            'thread_id' => $thread->id,
            'user_id' => $author->id,
            'title' => $data['question'],
            'voters_public' => $data['voters_public'],
            'closes_at' => now()->addDays(PollRules::FORUM_DURATION_DAYS),
        ]);

        foreach ($data['options'] as $position => $label) {
            $poll->options()->create(['label' => $label, 'position' => $position, 'needs_majority' => $data['majority'] === $position]);
        }
    }

    /** The author follows the thread; an existing subscription stays as it is. */
    public static function subscribe(User $user, ForumThread $thread): void
    {
        ForumSubscription::query()->firstOrCreate(
            ['user_id' => $user->id, 'thread_id' => $thread->id],
            ['notify_by_email' => (bool) $user->forum_notifications],
        );
    }

    /**
     * Title and description as one line of plain text each, validated (also for renaming by
     * moderators). An empty description becomes null.
     *
     * @return array{0: string, 1: string|null}
     *
     * @throws ValidationException
     */
    public static function titleAndDescription(string $title, ?string $description): array
    {
        $title = self::plain($title);
        $description = self::plain((string) $description);

        Validator::make(['title' => $title, 'description' => $description], [
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'title.required' => 'Bitte gib einen Titel ein.',
            'title.min' => 'Der Titel braucht mindestens 3 Zeichen.',
            'title.max' => 'Der Titel darf höchstens 120 Zeichen lang sein.',
            'description.max' => 'Die Beschreibung darf höchstens 255 Zeichen lang sein.',
        ])->validate();

        return [$title, $description === '' ? null : $description];
    }

    /** One line of plain text: trimmed, whitespace runs and control characters collapsed. */
    private static function plain(string $value): string
    {
        return trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', $value));
    }
}
