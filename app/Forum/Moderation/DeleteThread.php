<?php

namespace App\Forum\Moderation;

use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * A moderator soft-deletes a thread with all its posts; ForumPostDeleted for each post this
 * call deleted (points). A thread deleted meanwhile (stale model, second moderator) is left
 * alone: no second round of events.
 */
class DeleteThread
{
    /** Posts loaded at once for the events (the longest legacy threads hold 30,000 posts). */
    private const EVENT_CHUNK = 500;

    public function handle(User $moderator, ForumThread $thread): void
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);

        $postIds = DB::transaction(function () use ($thread): ?array {
            if (! ForumThread::query()->whereKey($thread->id)->lockForUpdate()->exists()) {
                return null;
            }

            // Locks the posts still there: exactly these are deleted below (and get an event).
            $ids = ForumPost::query()->where('thread_id', $thread->id)->lockForUpdate()->pluck('id')
                ->map(fn ($id): int => (int) $id)->all();
            $now = now();

            // One statement by thread for long threads; no body changes (no ForumHtml needed).
            ForumPost::query()->where('thread_id', $thread->id)
                ->update(['deleted_at' => $now, 'locally_modified_at' => $now]);

            $thread->forceFill(['locally_modified_at' => $now])->save();
            $thread->delete();

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);

            return $ids;
        });

        if ($postIds === null) {
            return;
        }

        foreach (array_chunk($postIds, self::EVENT_CHUNK) as $chunk) {
            foreach (ForumPost::onlyTrashed()->whereKey($chunk)->orderBy('id')->get() as $post) {
                event(new ForumPostDeleted($post, $moderator));
            }
        }

        ModerationLog::record($moderator, 'thread-deleted', $thread, [
            'thread_id' => $thread->id,
            'forum_id' => $thread->forum_id,
        ]);

        // Last: the posts were deleted by a bulk update (no model events), remove them from
        // the index; an engine error must not skip the events and the log.
        $thread->syncPostsToSearch();
    }
}
