<?php

namespace App\Forum\Moderation;

use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A moderator soft-deletes a post (ForumPostDeleted: points are deducted). The first post
 * of a thread goes only together with the thread (DeleteThread).
 */
class DeletePost
{
    public const FIRST_POST_MESSAGE = 'Den ersten Beitrag eines Themas löschst du nur zusammen mit dem Thema.';

    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumPost $post): void
    {
        Gate::forUser($moderator)->authorize('moderate', $post);

        /** @var ForumThread $thread policy moderate: the thread exists */
        $thread = $post->thread;

        if ($thread->firstPost()?->is($post)) {
            throw ValidationException::withMessages(['post' => self::FIRST_POST_MESSAGE]);
        }

        $deleted = DB::transaction(function () use ($post, $thread): bool {
            if (! $post->deleteOnce(['locally_modified_at' => now()])) {
                return false;
            }

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);

            return true;
        });

        // Deleted meanwhile (stale model, second moderator): no second event, no log.
        if (! $deleted) {
            return;
        }

        event(new ForumPostDeleted($post, $moderator));

        ModerationLog::record($moderator, 'post-deleted', $post, [
            'post_id' => $post->id,
            'thread_id' => $thread->id,
        ]);
    }
}
