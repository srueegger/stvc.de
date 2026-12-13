<?php

namespace App\Forum\Actions;

use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The author soft-deletes the own last post of a thread (ForumPostPolicy::delete). Was it the
 * only post, the thread goes too. Returns the thread; trashed() tells whether it is gone.
 */
class DeleteOwnPost
{
    public function handle(User $author, ForumPost $post): ForumThread
    {
        Gate::forUser($author)->authorize('delete', $post);

        /** @var ForumThread $thread policy: the thread exists */
        $thread = $post->thread;

        $deleted = DB::transaction(function () use ($post, $thread): bool {
            if (! $post->deleteOnce()) {
                return false;
            }

            if (! $thread->posts()->exists()) {
                $thread->delete();
            }

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);

            return true;
        });

        // Deleted by a racing request already: that one fired the event.
        if ($deleted) {
            event(new ForumPostDeleted($post, $author));
        }

        return $thread;
    }
}
