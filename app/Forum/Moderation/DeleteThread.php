<?php

namespace App\Forum\Moderation;

use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** A moderator soft-deletes a thread with all its posts; ForumPostDeleted for each post (points). */
class DeleteThread
{
    public function handle(User $moderator, ForumThread $thread): void
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);

        $posts = $thread->posts()->get();

        DB::transaction(function () use ($thread, $posts): void {
            $now = now();

            // One statement for long threads; no body changes (no ForumHtml needed).
            ForumPost::query()->whereKey($posts->modelKeys())
                ->update(['deleted_at' => $now, 'locally_modified_at' => $now]);

            $posts->each(function (ForumPost $post) use ($now): void {
                $post->forceFill(['deleted_at' => $now, 'locally_modified_at' => $now])->syncOriginal();
            });

            $thread->forceFill(['locally_modified_at' => $now])->save();
            $thread->delete();

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);
        });

        // The posts were deleted by a bulk update (no model events): remove them from the index.
        $thread->syncPostsToSearch();

        foreach ($posts as $post) {
            event(new ForumPostDeleted($post, $moderator));
        }

        ModerationLog::record($moderator, 'thread-deleted', $thread, [
            'thread_id' => $thread->id,
            'forum_id' => $thread->forum_id,
        ]);
    }
}
