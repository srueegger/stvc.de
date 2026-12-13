<?php

use App\Forum\ForumAccess;
use App\Forum\Legacy\LegacyForumUrl;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;

/** A forum with the given (legacy) id in its own category. */
function legacyForumUrlTestForum(int $id, array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create(['id' => $id, ...$attributes]);
}

/** A thread with the given (legacy) id and $posts visible posts. */
function legacyForumUrlTestThread(int $id, Forum $forum, int $posts = 60, array $attributes = []): ForumThread
{
    $thread = ForumThread::factory()->for($forum)->createQuietly(['id' => $id, 'title' => 'Warpkern im Test', ...$attributes]);
    if ($posts > 0) {
        ForumPost::factory()->count($posts)->for($thread, 'thread')->createQuietly(['author_id' => $thread->author_id]);
    }

    return $thread;
}

it('sends old thread addresses to the thread page with the converted page number', function (string $path) {
    $thread = legacyForumUrlTestThread(12, legacyForumUrlTestForum(3));

    $this->get($path)->assertStatus(301)->assertHeader('Location', url($thread->url(2)));
})->with([
    '/community/forum/themaid-12-seite-3.stvc',
    '/community/forum/themaid-12-seite-3-ergebnisanzeigen.stvc',
    '/community/forum/THEMAID-12-Seite-3.STVC',
    '/community/forum/themaid-12-seite-3.php',
    '/community/forum/beitraege.php?themaid=12&seite=3',
    '/community/forum/beitraege.stvc?seite=3&themaid=12',
    '/community/forum/Beitraege.PHP?amp;themaid=12&amp;seite=3',
]);

it('converts old thread pages of ten posts to new pages of twenty', function (int $old, int $new) {
    $thread = legacyForumUrlTestThread(12, legacyForumUrlTestForum(3));

    $this->get("/community/forum/themaid-12-seite-{$old}.stvc")->assertStatus(301)->assertHeader('Location', url($thread->url($new)));
})->with([
    [1, 1],
    [2, 1],
    [3, 2],
    [4, 2],
    [5, 3],
    [6, 3],
]);

it('sends an old thread address without page to the first page', function () {
    $thread = legacyForumUrlTestThread(12, legacyForumUrlTestForum(3));

    $this->get('/community/forum/themaid-12.stvc')->assertStatus(301)->assertHeader('Location', url($thread->url()));
    $this->get('/community/forum/beitraege.php?themaid=12')->assertStatus(301)->assertHeader('Location', url($thread->url()));
});

it('never sends an old page beyond the last page of the thread', function () {
    $thread = legacyForumUrlTestThread(12, legacyForumUrlTestForum(3), posts: 25);

    $this->get('/community/forum/themaid-12-seite-9.stvc')->assertStatus(301)->assertHeader('Location', url($thread->url(2)));
});

it('sends an old address of a merged thread to its final target', function () {
    $forum = legacyForumUrlTestForum(3);
    $target = legacyForumUrlTestThread(14, $forum, attributes: ['title' => 'Zielthema']);
    legacyForumUrlTestThread(13, $forum, 0, ['merged_into_id' => 14]);
    legacyForumUrlTestThread(12, $forum, 0, ['merged_into_id' => 13]);

    $this->get('/community/forum/themaid-12.stvc')->assertStatus(301)->assertHeader('Location', url($target->url()));
    $this->get('/community/forum/themaid-12-seite-3.stvc')->assertStatus(301)->assertHeader('Location', url($target->url()));
});

it('treats threads that are not public like unknown ones', function (string $path) {
    $admins = legacyForumUrlTestForum(4, ['access' => ForumAccess::Admins]);
    $moderators = legacyForumUrlTestForum(5, ['access' => ForumAccess::Moderators]);
    $public = legacyForumUrlTestForum(3);
    legacyForumUrlTestThread(20, $admins, 1);
    legacyForumUrlTestThread(21, $moderators, 1);
    legacyForumUrlTestThread(22, $public, 1)->delete();
    $hiddenTarget = legacyForumUrlTestThread(23, $admins, 1);
    legacyForumUrlTestThread(24, $public, 0, ['merged_into_id' => $hiddenTarget->id]);
    $deletedTarget = legacyForumUrlTestThread(25, $public, 1);
    $deletedTarget->delete();
    legacyForumUrlTestThread(26, $public, 0, ['merged_into_id' => $deletedTarget->id]);
    $publicTarget = legacyForumUrlTestThread(27, $public, 1);
    legacyForumUrlTestThread(28, $admins, 0, ['merged_into_id' => $publicTarget->id]);
    legacyForumUrlTestThread(29, $moderators, 0, ['merged_into_id' => $publicTarget->id]);

    $this->get($path)->assertStatus(302)->assertHeader('Location', url('/forum'));
})->with([
    'admins forum' => '/community/forum/themaid-20.stvc',
    'moderators forum' => '/community/forum/themaid-21-seite-2.stvc',
    'deleted thread' => '/community/forum/beitraege.php?themaid=22',
    'merged into a thread in an admins forum' => '/community/forum/themaid-24.stvc',
    'merged into a deleted thread' => '/community/forum/themaid-26.stvc',
    'admins thread merged into a public thread' => '/community/forum/themaid-28.stvc',
    'moderators thread merged into a public thread' => '/community/forum/beitraege.php?themaid=29&seite=2',
    'unknown thread' => '/community/forum/themaid-999.stvc',
    'no thread id' => '/community/forum/beitraege.php?themaid=abc',
]);

it('sends old post addresses to the permalink', function (string $path) {
    $thread = legacyForumUrlTestThread(12, legacyForumUrlTestForum(3), 0);
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['id' => 500]);

    $this->get($path)->assertStatus(301)->assertHeader('Location', url('/forum/beitrag/500'));
})->with([
    '/community/forum/beitragid-500.stvc',
    '/community/forum/BeitragID-500.STVC',
    '/community/forum/beitragid.php?beitragid=500',
]);

it('treats posts that are not public like unknown ones', function (string $path) {
    $public = legacyForumUrlTestForum(3);
    $thread = legacyForumUrlTestThread(12, $public, 0);
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['id' => 501, 'is_hidden' => true]);
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['id' => 502])->delete();
    $admins = legacyForumUrlTestThread(13, legacyForumUrlTestForum(4, ['access' => ForumAccess::Admins]), 0);
    ForumPost::factory()->for($admins, 'thread')->createQuietly(['id' => 503]);

    $this->get($path)->assertStatus(302)->assertHeader('Location', url('/forum'));
})->with([
    '/community/forum/beitragid-501.stvc',
    '/community/forum/beitragid-502.stvc',
    '/community/forum/beitragid-503.stvc',
    '/community/forum/beitragid-999.stvc',
    '/community/forum/beitragid.php',
]);

it('sends old forum addresses to the forum with the converted page number', function (string $path, int $page) {
    $forum = legacyForumUrlTestForum(3, ['slug' => 'raumschiffe']);
    // 61 listed threads: three pages of 30.
    ForumThread::factory()->count(61)->for($forum)->createQuietly(['author_id' => User::factory()->create()->id]);

    $target = $page > 1 ? "/forum/raumschiffe?page={$page}" : '/forum/raumschiffe';
    $this->get($path)->assertStatus(301)->assertHeader('Location', url($target));
})->with([
    ['/community/forum/forumid-3.stvc', 1],
    ['/community/forum/forumid-3-zeitraum-alle-seite-2.stvc', 1],
    ['/community/forum/forumid-3-zeitraum-30-seite-3.stvc', 2],
    ['/community/forum/forumid-3-zeitraum-alle-seite-4.stvc', 3],
    ['/community/forum/ForumID-3.PHP', 1],
    ['/community/forum/themen.php?forumid=3', 1],
    ['/community/forum/themen.php?forumid=3&seite=4&zeitraum=alle', 3],
]);

it('never sends an old forum page beyond the last page of the forum', function () {
    $forum = legacyForumUrlTestForum(3, ['slug' => 'raumschiffe']);
    ForumThread::factory()->count(31)->for($forum)->createQuietly(['author_id' => User::factory()->create()->id]);
    // Deleted and merged threads are not listed and do not count.
    $author = User::factory()->create()->id;
    ForumThread::factory()->count(20)->for($forum)->createQuietly(['author_id' => $author, 'deleted_at' => now()]);
    $target = ForumThread::query()->where('forum_id', $forum->id)->value('id');
    ForumThread::factory()->count(20)->for($forum)->createQuietly(['author_id' => $author, 'merged_into_id' => $target]);

    $this->get('/community/forum/forumid-3-zeitraum-alle-seite-9.stvc')->assertStatus(301)->assertHeader('Location', url('/forum/raumschiffe?page=2'));
    $this->get('/community/forum/themen.php?forumid=3&seite=4')->assertStatus(301)->assertHeader('Location', url('/forum/raumschiffe?page=2'));
});

it('sends every page of an empty forum to its first page', function () {
    legacyForumUrlTestForum(3, ['slug' => 'raumschiffe']);

    $this->get('/community/forum/forumid-3-zeitraum-alle-seite-5.stvc')->assertStatus(301)->assertHeader('Location', url('/forum/raumschiffe'));
});

it('treats forums that are not public like unknown ones', function (string $path) {
    legacyForumUrlTestForum(4, ['access' => ForumAccess::Admins]);
    legacyForumUrlTestForum(5, ['access' => ForumAccess::Moderators]);

    $this->get($path)->assertStatus(302)->assertHeader('Location', url('/forum'));
})->with([
    '/community/forum/forumid-4.stvc',
    '/community/forum/themen.php?forumid=5',
    '/community/forum/forumid-999-zeitraum-alle-seite-2.stvc',
]);

it('sends every other old forum address to the forum index', function (string $path) {
    $this->get($path)->assertStatus(302)->assertHeader('Location', url('/forum'));
})->with([
    '/community/forum/favoriten.stvc',
    '/community/forum/favoriten.php',
    '/community/forum/',
    '/community/forum',
    '/Community/Forum/index.php',
    '/community/forum/24.php',
    '/community/forum/suchen.php?posting=true&suchwort=warp',
    '/community/forum/suche-warp-forum-alle-zeitraum-alle-seite-2.stvc',
    '/community/forum/feed.php',
    '/community/forum/antworten-themaid-12.stvc',
    '/community/forum/zitieren-beitragid-500-themaid-12.stvc',
    '/community/forum/forum-als-gelesen-markieren.stvc',
    '/community/forum/irgendwas/ganz/tief',
]);

it('resolves to the forum index as fallback, never to null below the old forum', function () {
    expect(LegacyForumUrl::resolve('/community/forum/unbekannt.stvc', []))->toBe('/forum')
        ->and(LegacyForumUrl::resolve('/community/forum', []))->toBe('/forum')
        ->and(LegacyForumUrl::resolve('/community/chat.php', []))->toBeNull()
        ->and(LegacyForumUrl::resolve('/community/forumsregeln.php', []))->toBeNull();
});

it('leaves other community addresses as they were', function () {
    $this->get('/community/chat.php')->assertStatus(302)->assertHeader('Location', url('/'));
    $this->get('/community/forumsregeln.php')->assertStatus(302)->assertHeader('Location', url('/'));
});
