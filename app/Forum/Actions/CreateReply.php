<?php

namespace App\Forum\Actions;

use App\Forum\Events\ForumPostCreated;
use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A verified member replies to a thread and subscribes to it. One reply per 20 seconds;
 * moderators of the forum are exempt.
 */
class CreateReply
{
    public const DECAY_SECONDS = 20;

    public const RATE_LIMIT_MESSAGE = 'Bitte warte kurz: Du kannst in :seconds Sekunden wieder antworten.';

    /**
     * @throws ValidationException
     */
    public function handle(User $author, ForumThread $thread, ?string $body): ForumPost
    {
        Gate::forUser($author)->authorize('reply', $thread);

        $body = PostBody::clean($body);

        $limited = ! $thread->forum->isModeratedBy($author);
        $key = 'forum-reply:'.$author->id;

        if ($limited && RateLimiter::tooManyAttempts($key, 1)) {
            throw ValidationException::withMessages([
                'body' => str_replace(':seconds', (string) max(1, RateLimiter::availableIn($key)), self::RATE_LIMIT_MESSAGE),
            ]);
        }

        $post = DB::transaction(function () use ($author, $thread, $body): ForumPost {
            $post = $thread->posts()->create(['author_id' => $author->id, 'body' => $body]);

            CreateThread::subscribe($author, $thread);
            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);

            return $post;
        });

        if ($limited) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }

        event(new ForumPostCreated($post));

        return $post;
    }
}
