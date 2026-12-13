<?php

namespace App\Forum\Actions;

use App\Forum\Events\ForumPostCreated;
use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A verified member starts a thread: title (plain text), optional description and the first
 * post. The author subscribes to the thread. Five new threads per hour; moderators of the forum are exempt.
 */
class CreateThread
{
    public const MAX_PER_HOUR = 5;

    public const RATE_LIMIT_MESSAGE = 'Bitte warte kurz: Du kannst höchstens fünf Themen pro Stunde eröffnen (wieder in :minutes Min.).';

    /**
     * @throws ValidationException
     */
    public function handle(User $author, Forum $forum, string $title, ?string $description, ?string $body): ForumThread
    {
        Gate::forUser($author)->authorize('createThread', $forum);

        [$title, $description] = self::titleAndDescription($title, $description);

        $body = PostBody::clean($body);

        $limited = ! $forum->isModeratedBy($author);
        $key = 'forum-thread:'.$author->id;

        if ($limited && RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages([
                'body' => str_replace(':minutes', (string) max(1, (int) ceil(RateLimiter::availableIn($key) / 60)), self::RATE_LIMIT_MESSAGE),
            ]);
        }

        [$thread, $post] = DB::transaction(function () use ($author, $forum, $title, $description, $body): array {
            $thread = ForumThread::query()->create([
                'forum_id' => $forum->id,
                'title' => $title,
                'description' => $description,
                'author_id' => $author->id,
            ]);

            $post = $thread->posts()->create(['author_id' => $author->id, 'body' => $body]);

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
