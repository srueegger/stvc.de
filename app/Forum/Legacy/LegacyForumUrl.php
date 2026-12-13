<?php

namespace App\Forum\Legacy;

use App\Models\Forum;
use App\Models\ForumPost;
use App\Models\ForumThread;
use Illuminate\Support\Facades\Gate;

/**
 * Old forum addresses below /community/forum/ (the old site rewrote .stvc to .php):
 *
 *   forumid-{N}[-zeitraum-{z}-seite-{P}].stvc, themen.php?forumid=N&seite=P => forum N
 *   themaid-{N}[-seite-{M}][-ergebnisanzeigen].stvc, beitraege.php?themaid=N&seite=M => thread N
 *   beitragid-{N}.stvc, beitragid.php?beitragid=N => permalink of post N
 *
 * Page numbers are converted to the new page sizes. Targets that are unknown or not public
 * (guest view) lead to the forum index, like every other old forum address: the redirect
 * never tells whether a thread exists.
 */
final class LegacyForumUrl
{
    /** Target of every old forum address without a public counterpart. */
    public const FALLBACK = '/forum';

    /** Posts per thread page on the old site. */
    public const LEGACY_POSTS_PER_PAGE = 10;

    /** Threads per forum page on the old site. */
    public const LEGACY_THREADS_PER_PAGE = 20;

    /**
     * Target of an old forum address; null outside /community/forum.
     *
     * @param  string  $path  normalized path (lower case, decoded, without trailing slash)
     * @param  array<string, string>  $query  query parameters with lower-case keys
     */
    public static function resolve(string $path, array $query): ?string
    {
        if ($path !== '/community/forum' && ! str_starts_with($path, '/community/forum/')) {
            return null;
        }

        $file = substr($path, strlen('/community/forum/'));

        if (preg_match('#^(?:forumid-(\d+)(?:-zeitraum-[a-z0-9]+-seite-(\d+))?|themen)\.(?:stvc|php)$#', $file, $m) === 1) {
            return self::forum(self::number($m[1] ?? null) ?? self::number($query['forumid'] ?? null), self::number($m[2] ?? null) ?? self::number($query['seite'] ?? null));
        }

        if (preg_match('#^(?:themaid-(\d+)(?:-seite-(\d+))?(?:-ergebnisanzeigen)?|beitraege)\.(?:stvc|php)$#', $file, $m) === 1) {
            return self::thread(self::number($m[1] ?? null) ?? self::number($query['themaid'] ?? null), self::number($m[2] ?? null) ?? self::number($query['seite'] ?? null));
        }

        if (preg_match('#^beitragid(?:-(\d+))?\.(?:stvc|php)$#', $file, $m) === 1) {
            return self::post(self::number($m[1] ?? null) ?? self::number($query['beitragid'] ?? null));
        }

        return self::FALLBACK;
    }

    /** Page on the new site that shows the first entry of an old page. */
    public static function convertPage(?int $oldPage, int $oldPerPage, int $newPerPage): int
    {
        $oldPage = max(1, $oldPage ?? 1);

        return (int) ceil((($oldPage - 1) * $oldPerPage + 1) / $newPerPage);
    }

    private static function forum(?int $id, ?int $page): string
    {
        $forum = $id === null ? null : Forum::query()->find($id);

        if ($forum === null || ! $forum->isVisibleTo(null)) {
            return self::FALLBACK;
        }

        $perPage = (int) config('stvc.forum.threads_per_page');
        // A page beyond the end would be a 404 (ForumController): cap at the last page.
        $lastPage = max(1, (int) ceil($forum->threads()->listed()->count() / $perPage));
        $page = min($lastPage, self::convertPage($page, self::LEGACY_THREADS_PER_PAGE, $perPage));

        return route('forum.show', $page > 1 ? ['forum' => $forum, 'page' => $page] : ['forum' => $forum], false);
    }

    /**
     * A merged thread leads to the first page of its final target (like ThreadController):
     * both the requested thread and the target must be public.
     */
    private static function thread(?int $id, ?int $page): string
    {
        $thread = $id === null ? null : ForumThread::withTrashed()->with('forum')->find($id);

        if ($thread === null || $thread->trashed() || ! $thread->forum->isVisibleTo(null)) {
            return self::FALLBACK;
        }

        $target = $thread->finalTarget();

        if ($target->trashed() || $target->merged_into_id !== null || ! $target->forum->isVisibleTo(null)) {
            return self::FALLBACK;
        }

        if ($target->isNot($thread)) {
            return $target->url();
        }

        $perPage = (int) config('stvc.forum.posts_per_page');
        // A page beyond the end would be a 404: old pages also counted posts deleted since.
        $lastPage = max(1, (int) ceil($thread->posts()->where('is_hidden', false)->count() / $perPage));

        return $thread->url(min($lastPage, self::convertPage($page, self::LEGACY_POSTS_PER_PAGE, $perPage)));
    }

    /** Only posts a guest may see (a merged one: the post it went into); the permalink finds the page itself. */
    private static function post(?int $id): string
    {
        $post = $id === null ? null : ForumPost::forPermalink($id);

        if ($post === null || Gate::forUser(null)->denies('view', $post)) {
            return self::FALLBACK;
        }

        return $post->url();
    }

    private static function number(?string $value): ?int
    {
        return $value !== null && preg_match('/^\d{1,9}$/', trim($value)) === 1 ? (int) trim($value) : null;
    }
}
