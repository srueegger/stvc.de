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

        DB::transaction(function () use ($post, $thread): void {
            $post->delete();

            if (! $thread->posts()->exists()) {
                $thread->delete();
            }

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);
        });

        event(new ForumPostDeleted($post, $author));

        return $thread;
    }
}
