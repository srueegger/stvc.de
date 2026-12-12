<?php

namespace App\Forum;

use App\Models\Forum;
use App\Models\ForumPost;
use App\Models\ForumThread;
use Illuminate\Support\Facades\DB;

/**
 * Denormalized counters of threads and forums. Only visible posts count: not hidden,
 * not deleted; forums count only listed threads (not deleted, not merged). Counters
 * never touch updated_at.
 */
class ForumCounters
{
    public static function thread(ForumThread $thread): void
    {
        $posts = ForumPost::query()->where('thread_id', $thread->id)->where('is_hidden', false);
        $last = (clone $posts)->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'created_at']);

        $thread->forceFill([
            'posts_count' => $posts->count(),
            'last_post_id' => $last?->id,
            'last_posted_at' => $last?->created_at,
        ]);

        ForumThread::withoutTimestamps(fn () => $thread->saveQuietly());
    }

    public static function forum(Forum $forum): void
    {
        $threads = ForumThread::query()->listed()->where('forum_id', $forum->id);
        $last = ForumPost::query()
            ->whereIn('thread_id', (clone $threads)->select('id'))
            ->where('is_hidden', false)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->first(['id']);

        $forum->forceFill([
            'threads_count' => (clone $threads)->count(),
            'posts_count' => (int) (clone $threads)->sum('posts_count'),
            'last_post_id' => $last?->id,
        ]);

        Forum::withoutTimestamps(fn () => $forum->saveQuietly());
    }

    /**
     * Recomputes the counters of all threads, then of all forums, in a few SQL statements
     * (for the import). Same rules as thread() and forum().
     */
    public static function rebuildAll(): void
    {
        DB::statement(<<<'SQL'
            UPDATE forum_threads t
            LEFT JOIN (
                SELECT thread_id, COUNT(*) AS cnt
                FROM forum_posts
                WHERE is_hidden = 0 AND deleted_at IS NULL
                GROUP BY thread_id
            ) c ON c.thread_id = t.id
            LEFT JOIN (
                SELECT thread_id, id, created_at
                FROM (
                    SELECT thread_id, id, created_at,
                        ROW_NUMBER() OVER (PARTITION BY thread_id ORDER BY created_at DESC, id DESC) AS rn
                    FROM forum_posts
                    WHERE is_hidden = 0 AND deleted_at IS NULL
                ) ranked
                WHERE rn = 1
            ) l ON l.thread_id = t.id
            SET t.posts_count = COALESCE(c.cnt, 0),
                t.last_post_id = l.id,
                t.last_posted_at = l.created_at
            SQL);

        DB::statement(<<<'SQL'
            UPDATE forums f
            LEFT JOIN (
                SELECT forum_id, COUNT(*) AS threads_cnt, SUM(posts_count) AS posts_cnt
                FROM forum_threads
                WHERE deleted_at IS NULL AND merged_into_id IS NULL
                GROUP BY forum_id
            ) c ON c.forum_id = f.id
            LEFT JOIN (
                SELECT forum_id, id
                FROM (
                    SELECT t.forum_id, p.id,
                        ROW_NUMBER() OVER (PARTITION BY t.forum_id ORDER BY p.created_at DESC, p.id DESC) AS rn
                    FROM forum_posts p
                    JOIN forum_threads t ON t.id = p.thread_id
                    WHERE p.is_hidden = 0 AND p.deleted_at IS NULL
                        AND t.deleted_at IS NULL AND t.merged_into_id IS NULL
                ) ranked
                WHERE rn = 1
            ) l ON l.forum_id = f.id
            SET f.threads_count = COALESCE(c.threads_cnt, 0),
                f.posts_count = COALESCE(c.posts_cnt, 0),
                f.last_post_id = l.id
            SQL);
    }
}
