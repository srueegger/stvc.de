<?php

namespace App\Forum;

use App\Models\Forum;
use App\Models\ForumThread;
use App\Models\ForumThreadRead;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * Read state of threads per member. A thread is unread when its last post is newer than
 * the latest of: the member's last visit of the thread, "mark all as read"
 * (users.forum_marked_read_at) and the registration (older posts never count as new).
 */
class ThreadReads
{
    public function markRead(User $user, ForumThread $thread): void
    {
        ForumThreadRead::query()->upsert(
            [['user_id' => $user->id, 'thread_id' => $thread->id, 'last_read_at' => now()]],
            ['user_id', 'thread_id'],
            ['last_read_at'],
        );
    }

    /**
     * Ids of the given threads with posts the member has not read yet. One query.
     *
     * @param  Collection<int, ForumThread>  $threads
     * @return array<int>
     */
    public function unreadThreadIds(User $user, Collection $threads): array
    {
        $since = $this->baseline($user);
        $candidates = $threads->filter(fn (ForumThread $t): bool => $t->last_posted_at !== null && $t->last_posted_at->greaterThan($since));

        if ($candidates->isEmpty()) {
            return [];
        }

        $reads = ForumThreadRead::query()
            ->where('user_id', $user->id)
            ->whereIn('thread_id', $candidates->map(fn (ForumThread $t): int => $t->id)->all())
            ->pluck('last_read_at', 'thread_id');

        return $candidates
            ->filter(function (ForumThread $t) use ($reads): bool {
                $read = $reads->get($t->id);

                return $read === null || $t->last_posted_at?->greaterThan($read) === true;
            })
            ->map(fn (ForumThread $t): int => $t->id)
            ->values()
            ->all();
    }

    /**
     * Ids of the given forums that contain a listed thread with unread posts. One query.
     *
     * @param  Collection<int, Forum>  $forums
     * @return array<int>
     */
    public function unreadForumIds(User $user, Collection $forums): array
    {
        if ($forums->isEmpty()) {
            return [];
        }

        return ForumThread::query()
            ->listed()
            ->whereIn('forum_threads.forum_id', $forums->map(fn (Forum $f): int => $f->id)->all())
            ->where('forum_threads.last_posted_at', '>', $this->baseline($user))
            ->leftJoin('forum_thread_reads', fn (JoinClause $join) => $join
                ->on('forum_thread_reads.thread_id', '=', 'forum_threads.id')
                ->where('forum_thread_reads.user_id', '=', $user->id))
            ->where(fn (Builder $q) => $q
                ->whereNull('forum_thread_reads.last_read_at')
                ->orWhereColumn('forum_threads.last_posted_at', '>', 'forum_thread_reads.last_read_at'))
            ->distinct()
            ->pluck('forum_threads.forum_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /** Posts up to this moment count as read regardless of thread visits. */
    private function baseline(User $user): CarbonInterface
    {
        $created = $user->created_at ?? now();
        $marked = $user->forum_marked_read_at;

        return $marked !== null && $marked->greaterThan($created) ? $marked : $created;
    }
}
