<?php

use App\Forum\ForumAccess;
use App\Forum\ForumCounters;
use App\Forum\ThreadReads;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\ForumThreadRead;
use App\Models\Page;
use App\Models\User;
use App\Routing\RedirectResolver;
use App\Support\SiteCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** A forum in its own category. */
function forumReadTestForum(array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create($attributes);
}

/**
 * A thread with $posts posts, one minute apart (oldest first), with up-to-date counters.
 *
 * @param  array<string, mixed>  $attributes
 */
function forumReadTestThread(Forum $forum, int $posts = 1, array $attributes = []): ForumThread
{
    $thread = ForumThread::factory()->for($forum)->createQuietly($attributes);
    $author = User::factory()->create();
    $start = now()->subMinutes($posts + 10);

    for ($i = 0; $i < $posts; $i++) {
        ForumPost::factory()->for($thread, 'thread')->createQuietly([
            'author_id' => $author->id,
            'created_at' => $start->copy()->addMinutes($i),
        ]);
    }

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return $thread->refresh();
}

/**
 * Number of queries of a GET on $path. A first GET warms what belongs to the signed-in
 * account (roles, avatar, last seen) and stays uncounted; the counted GET runs in a fresh
 * session (so it counts the view of a thread) with an empty page cache.
 */
function forumReadTestQueries(string $path): int
{
    test()->get($path)->assertOk();
    test()->flushSession();
    SiteCache::flush();
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($path)->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $queries;
}

it('shows guests only open forums and no last post of a moderators forum', function () {
    $open = forumReadTestForum(['name' => 'Offene Brücke', 'description' => 'Für alle.']);
    $secret = forumReadTestForum(['name' => 'Bereitschaftsraum', 'access' => ForumAccess::Moderators]);
    forumReadTestThread($open, 2, ['title' => 'Offenes Thema']);
    forumReadTestThread($secret, 3, ['title' => 'Geheimes Thema']);

    $this->get('/forum')
        ->assertOk()
        ->assertSeeText('Offene Brücke')
        ->assertSeeText('Für alle.')
        ->assertSeeText('Offenes Thema')
        ->assertDontSeeText('Bereitschaftsraum')
        ->assertDontSeeText('Geheimes Thema');

    $this->get('/forum/'.$secret->slug)->assertNotFound();
    $this->get('/forum/'.$open->slug)->assertOk()->assertSeeText('Offenes Thema');
});

it('shows a moderator the own moderators forum', function () {
    $secret = forumReadTestForum(['name' => 'Bereitschaftsraum', 'access' => ForumAccess::Moderators]);
    forumReadTestThread($secret, 1, ['title' => 'Geheimes Thema']);
    $moderator = User::factory()->create();
    $secret->moderators()->attach($moderator, ['confirmed_at' => now()]);

    $this->actingAs($moderator)->get('/forum')->assertOk()->assertSeeText('Bereitschaftsraum')->assertSeeText('Geheimes Thema');
    $this->actingAs($moderator)->get('/forum/'.$secret->slug)->assertOk()->assertSeeText('Geheimes Thema');
});

it('lists pinned threads first, then by last post, with replies, views and flags', function () {
    $forum = forumReadTestForum();
    $old = forumReadTestThread($forum, 1, ['title' => 'Altes Thema']);
    $new = forumReadTestThread($forum, 3, ['title' => 'Neues Thema', 'is_closed' => true, 'views' => 77]);
    $pinned = forumReadTestThread($forum, 1, ['title' => 'Angepinntes Thema', 'is_pinned' => true]);
    ForumThread::withoutTimestamps(fn () => $old->forceFill(['last_posted_at' => now()->subYear()])->saveQuietly());
    ForumThread::withoutTimestamps(fn () => $pinned->forceFill(['last_posted_at' => now()->subYears(2)])->saveQuietly());

    $this->get('/forum/'.$forum->slug)
        ->assertOk()
        ->assertSeeTextInOrder(['Angepinntes Thema', 'Neues Thema', 'Altes Thema'])
        ->assertSee('data-test="thread-pinned"', false)
        ->assertSee('data-test="thread-closed"', false)
        ->assertSee('data-test="thread-replies">2<', false)
        ->assertSee('data-test="thread-views">77<', false)
        ->assertSee('href="'.$new->url().'"', false);
});

it('pages forums by 30 threads and keeps page 2 out of the index', function () {
    $forum = forumReadTestForum();
    for ($i = 0; $i < 31; $i++) {
        ForumThread::factory()->for($forum)->createQuietly(['last_posted_at' => now()->subMinutes($i)]);
    }

    $this->get('/forum/'.$forum->slug)->assertOk()->assertDontSee('noindex', false);
    $this->get('/forum/'.$forum->slug.'?page=2')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/forum/'.$forum->slug.'?page=3')->assertNotFound();
});

it('shows a hidden post only to a moderator of the forum, marked as hidden', function () {
    $forum = forumReadTestForum();
    $thread = forumReadTestThread($forum, 1);
    ForumPost::factory()->for($thread, 'thread')->hidden()->createQuietly(['body' => '<p>Verborgene Nachricht</p>']);
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    $this->get($thread->url())->assertOk()->assertDontSeeText('Verborgene Nachricht')->assertDontSeeText('Ausgeblendet');
    $this->actingAs(User::factory()->create())->get($thread->url())->assertDontSeeText('Verborgene Nachricht');
    $this->actingAs($moderator)->get($thread->url())->assertSeeText('Verborgene Nachricht')->assertSeeText('Ausgeblendet');
});

it('renders the thread with anchors, subject, body and edit note', function () {
    $thread = forumReadTestThread(forumReadTestForum(['name' => 'Maschinenraum']), 0, ['title' => 'Warpkern-Diagnose']);
    $post = ForumPost::factory()->for($thread, 'thread')->createQuietly([
        'subject' => 'Betreff im Test',
        'body' => '<blockquote><p>Zitat</p></blockquote><p>Antwort <strong>fett</strong></p>',
        'edited_at' => now()->setDate(2024, 5, 6),
    ]);

    $this->get($thread->url())
        ->assertOk()
        ->assertSee('id="beitrag-'.$post->id.'"', false)
        ->assertSeeText('Betreff im Test')
        ->assertSee('<blockquote><p>Zitat</p></blockquote><p>Antwort <strong>fett</strong></p>', false)
        ->assertSeeText('Bearbeitet am 6. Mai 2024')
        ->assertSee('<h1', false)
        ->assertSeeTextInOrder(['Startseite', 'Forum', 'Maschinenraum', 'Warpkern-Diagnose']);
});

it('redirects a wrong or missing slug permanently to the canonical url', function () {
    $thread = forumReadTestThread(forumReadTestForum(), 25, ['title' => 'Richtiger Titel']);

    $this->get("/forum/thema/{$thread->id}-falscher-titel")->assertRedirect($thread->url())->assertStatus(301);
    $this->get("/forum/thema/{$thread->id}")->assertRedirect($thread->url())->assertStatus(301);
    $this->get("/forum/thema/{$thread->id}-falsch?page=2")->assertRedirect($thread->url(2))->assertStatus(301);
    $this->get($thread->url())->assertOk();
    $this->get($thread->url(2))->assertOk();
    $this->get($thread->url(3))->assertNotFound();
});

it('caps long slugs at a word boundary', function () {
    $thread = forumReadTestThread(forumReadTestForum(), 1, ['title' => str_repeat('Raumschiff Voyager ', 12)]);
    $slug = substr($thread->url(), strlen("/forum/thema/{$thread->id}-"));

    expect(strlen($slug))->toBeLessThanOrEqual(ForumThread::SLUG_MAX_LENGTH)
        ->and($slug)->toStartWith('raumschiff-voyager-')
        ->and($slug)->not->toEndWith('-')
        ->and($slug)->toMatch('/(raumschiff|voyager)$/');

    $this->get($thread->url())->assertOk();
});

it('sends merged threads permanently to the final target', function () {
    $forum = forumReadTestForum();
    $target = forumReadTestThread($forum, 1, ['title' => 'Zielthema']);
    $middle = forumReadTestThread($forum, 1, ['merged_into_id' => $target->id]);
    $source = forumReadTestThread($forum, 1, ['merged_into_id' => $middle->id]);

    $this->get($source->url())->assertStatus(301)->assertRedirect($target->url());
});

it('answers 404 for deleted threads, merges into deleted or invisible targets and invisible forums', function () {
    $forum = forumReadTestForum();
    $secret = forumReadTestForum(['access' => ForumAccess::Moderators]);

    $deleted = forumReadTestThread($forum, 1);
    $deleted->delete();
    $deletedTarget = forumReadTestThread($forum, 1);
    $deletedTarget->delete();
    $intoDeleted = forumReadTestThread($forum, 1, ['merged_into_id' => $deletedTarget->id]);
    $hiddenTarget = forumReadTestThread($secret, 1);
    $intoHidden = forumReadTestThread($forum, 1, ['merged_into_id' => $hiddenTarget->id]);

    $this->get($deleted->url())->assertNotFound();
    $this->get($intoDeleted->url())->assertNotFound();
    $this->get($intoHidden->url())->assertNotFound();
    $this->get($hiddenTarget->url())->assertNotFound();
    $this->get('/forum/thema/999999-gibt-es-nicht')->assertNotFound();
});

it('resolves a permalink to the page of the post', function () {
    $thread = forumReadTestThread(forumReadTestForum(), 50);
    $posts = $thread->posts()->orderBy('created_at')->orderBy('id')->get();
    $post45 = $posts[44];

    $this->get($post45->url())->assertStatus(302)->assertRedirect($thread->url(3).'#beitrag-'.$post45->id);
    $this->get($posts[0]->url())->assertRedirect($thread->url().'#beitrag-'.$posts[0]->id);
});

it('counts only visible posts for the permalink position', function () {
    $forum = forumReadTestForum();
    $thread = forumReadTestThread($forum, 20);
    $first = $thread->posts()->orderBy('created_at')->orderBy('id')->first();
    $first->forceFill(['is_hidden' => true])->saveQuietly();
    $extra = ForumPost::factory()->for($thread, 'thread')->createQuietly(['created_at' => now()]);
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    $this->get($extra->url())->assertRedirect($thread->url().'#beitrag-'.$extra->id);
    $this->actingAs($moderator)->get($extra->url())->assertRedirect($thread->url(2).'#beitrag-'.$extra->id);
});

it('answers 404 for permalinks of hidden, deleted, invisible or unknown posts', function () {
    $forum = forumReadTestForum();
    $thread = forumReadTestThread($forum, 1);
    $hidden = ForumPost::factory()->for($thread, 'thread')->hidden()->createQuietly();
    $deleted = ForumPost::factory()->for($thread, 'thread')->createQuietly();
    $deleted->delete();
    $secret = forumReadTestThread(forumReadTestForum(['access' => ForumAccess::Admins]), 1);
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    $this->get($hidden->url())->assertNotFound();
    $this->get($deleted->url())->assertNotFound();
    $this->get($secret->posts()->first()->url())->assertNotFound();
    $this->get('/forum/beitrag/99999999')->assertNotFound();
    $this->actingAs($moderator)->get($hidden->url())->assertRedirect($thread->url().'#beitrag-'.$hidden->id);
});

it('keeps the number of queries of a thread page constant and small', function () {
    $forum = forumReadTestForum();
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Langes Thema']);
    $authors = User::factory()->count(20)->create()->pluck('id');
    $start = now()->subDays(30);
    $rows = [];

    for ($i = 0; $i < 2000; $i++) {
        $at = $start->copy()->addMinutes($i);
        $rows[] = [
            'thread_id' => $thread->id,
            'author_id' => $authors[$i % 20],
            'body' => '<p>Beitrag '.$i.'</p>',
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        ForumPost::query()->insert($chunk);
    }
    ForumCounters::thread($thread);
    $thread->refresh();

    $first = forumReadTestQueries($thread->url());
    $last = forumReadTestQueries($thread->url(100));

    expect($last)->toBe($first)->and($first)->toBeLessThanOrEqual(15);

    $member = User::factory()->create();
    $this->actingAs($member);
    // One more for members: the open friend requests in the navigation (like the subscriptions).
    expect(forumReadTestQueries($thread->url(100)))->toBeLessThanOrEqual(16);
});

it('keeps the number of queries of the forum page and the overview constant', function () {
    $forum = forumReadTestForum();
    forumReadTestThread($forum, 1);
    $this->actingAs(User::factory()->create());

    $add = function () use ($forum) {
        for ($i = 0; $i < 59; $i++) {
            forumReadTestThread($forum, 1, ['is_pinned' => $i % 10 === 0, 'is_closed' => $i % 7 === 0]);
        }
        for ($i = 0; $i < 5; $i++) {
            forumReadTestThread(forumReadTestForum(), 1);
        }
    };

    $forumPage = forumReadTestQueries('/forum/'.$forum->slug);
    $overview = forumReadTestQueries('/forum');
    $add();

    expect(forumReadTestQueries('/forum/'.$forum->slug))->toBe($forumPage)
        ->and(forumReadTestQueries('/forum'))->toBe($overview);
});

it('renders all four author cases without leaking hidden nicknames', function () {
    $forum = forumReadTestForum();
    $thread = forumReadTestThread($forum, 0, ['title' => 'Autorenthema']);
    $member = User::factory()->create(['name' => 'Sichtbarer Kapitän', 'rank' => 'Commander']);
    $member->addMedia(UploadedFile::fake()->image('avatar.jpg', 120, 120))->toMediaCollection('avatar');
    $anonymized = User::factory()->anonymized()->create(['name' => 'Gelöschter Nick']);
    $hider = User::factory()->create(['name' => 'Verborgener Nick']);

    ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $member->id, 'created_at' => now()->subMinutes(4)]);
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $anonymized->id, 'created_at' => now()->subMinutes(3)]);
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $hider->id, 'author_hidden' => true, 'created_at' => now()->subMinutes(2)]);
    ForumPost::factory()->for($thread, 'thread')->guest('Gast Reisender')->createQuietly(['created_at' => now()->subMinute()]);
    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    $this->get($thread->url())
        ->assertOk()
        ->assertSeeText('Sichtbarer Kapitän')
        ->assertSee('href="'.$member->profileUrl().'"', false)
        ->assertSeeText('Commander')
        ->assertSee($member->fresh()->getFirstMedia('avatar')->getUrl('thumb'), false)
        ->assertSeeText(User::ANONYMIZED_NAME)
        ->assertSeeText(ForumPost::HIDDEN_AUTHOR_LABEL)
        ->assertSeeText('Gast Reisender')
        ->assertDontSee('Gelöschter Nick', false)
        ->assertDontSee('Verborgener Nick', false);

    // The last post of the hidden author appears in the forum lists too.
    ForumPost::query()->where('author_id', $hider->id)->update(['created_at' => now()]);
    ForumCounters::thread($thread);
    ForumCounters::forum($forum);
    ForumThread::withoutTimestamps(fn () => $thread->forceFill(['author_id' => $hider->id, 'author_hidden' => true])->saveQuietly());

    $this->get('/forum/'.$forum->slug)->assertOk()->assertSeeText(ForumPost::HIDDEN_AUTHOR_LABEL)->assertDontSee('Verborgener Nick', false);
    $this->get('/forum')->assertOk()->assertSeeText(ForumPost::HIDDEN_AUTHOR_LABEL)->assertDontSee('Verborgener Nick', false);
});

it('marks threads and forums with new posts as unread until the member reads them', function () {
    $member = User::factory()->create(['created_at' => now()->subYear()]);
    $forum = forumReadTestForum();
    $read = forumReadTestThread($forum, 1, ['title' => 'Gelesenes Thema']);
    ForumThreadRead::query()->create(['user_id' => $member->id, 'thread_id' => $read->id, 'last_read_at' => now()]);
    $this->actingAs($member);

    $this->get('/forum')->assertDontSee('data-test="forum-unread"', false);
    $this->get('/forum/'.$forum->slug)->assertDontSee('data-test="thread-unread"', false);

    $this->travel(5)->minutes();
    $new = forumReadTestThread($forum, 0, ['title' => 'Frisches Thema']);
    ForumPost::factory()->for($new, 'thread')->createQuietly(['created_at' => now()]);
    ForumCounters::thread($new);
    ForumCounters::forum($forum);

    $this->get('/forum')->assertSee('data-test="forum-unread"', false);
    $this->get('/forum/'.$forum->slug)->assertSee('data-test="thread-unread"', false);

    $this->travel(1)->minutes();
    $this->get($new->url())->assertOk();

    $this->get('/forum')->assertDontSee('data-test="forum-unread"', false);
    $this->get('/forum/'.$forum->slug)->assertDontSee('data-test="thread-unread"', false);
});

it('shows guests no unread markers', function () {
    $forum = forumReadTestForum();
    forumReadTestThread($forum, 1);

    $this->get('/forum')->assertDontSee('data-test="forum-unread"', false);
    $this->get('/forum/'.$forum->slug)->assertDontSee('data-test="thread-unread"', false);
});

it('computes unread threads from reads, the mark-all time and the registration', function () {
    $member = User::factory()->create(['created_at' => now()->subDays(10), 'forum_marked_read_at' => now()->subDays(5)]);
    $forum = forumReadTestForum();
    $make = fn (int $daysAgo) => ForumThread::factory()->for($forum)->createQuietly(['last_posted_at' => now()->subDays($daysAgo)]);

    $beforeMarked = $make(6);
    $afterMarked = $make(4);
    $readAfter = $make(3);
    $readBefore = $make(1);
    $empty = ForumThread::factory()->for($forum)->createQuietly(['last_posted_at' => null]);
    ForumThreadRead::query()->create(['user_id' => $member->id, 'thread_id' => $readAfter->id, 'last_read_at' => now()->subDays(2)]);
    ForumThreadRead::query()->create(['user_id' => $member->id, 'thread_id' => $readBefore->id, 'last_read_at' => now()->subDays(2)]);

    $threads = collect([$beforeMarked, $afterMarked, $readAfter, $readBefore, $empty]);
    $reads = app(ThreadReads::class);

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $unread = $reads->unreadThreadIds($member, $threads);

    expect($unread)->toEqualCanonicalizing([$afterMarked->id, $readBefore->id])
        ->and($queries)->toBe(1);

    $reads->markRead($member, $readBefore);
    $reads->markRead($member, $readBefore);

    expect($reads->unreadThreadIds($member, $threads))->toBe([$afterMarked->id])
        ->and(ForumThreadRead::query()->where('user_id', $member->id)->where('thread_id', $readBefore->id)->count())->toBe(1);
});

it('counts a view once per session without touching updated_at', function () {
    $thread = forumReadTestThread(forumReadTestForum(), 1);
    ForumThread::withoutTimestamps(fn () => $thread->forceFill(['updated_at' => now()->subYear()])->saveQuietly());
    $updatedAt = $thread->fresh()->updated_at;

    $this->get($thread->url())->assertOk();
    $this->get($thread->url())->assertOk();

    expect($thread->fresh()->views)->toBe(1)
        ->and($thread->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();

    $this->flushSession();
    $this->get($thread->url())->assertOk();

    expect($thread->fresh()->views)->toBe(2);
});

it('resets the notification of the subscription of the viewer', function () {
    $thread = forumReadTestThread(forumReadTestForum(), 1);
    $member = User::factory()->create();
    $other = User::factory()->create();
    $mine = ForumSubscription::factory()->create(['user_id' => $member->id, 'thread_id' => $thread->id, 'notified_at' => now()]);
    $theirs = ForumSubscription::factory()->create(['user_id' => $other->id, 'thread_id' => $thread->id, 'notified_at' => now()]);

    $this->actingAs($member)->get($thread->url())->assertOk();

    expect($mine->fresh()->notified_at)->toBeNull()
        ->and($theirs->fresh()->notified_at)->not->toBeNull();
});

it('indexes thread pages with a canonical url on themselves', function () {
    $thread = forumReadTestThread(forumReadTestForum(), 25);

    $this->get($thread->url(2))
        ->assertOk()
        ->assertDontSee('noindex', false)
        ->assertSee('<link rel="canonical" href="'.url($thread->url(2)).'">', false);
    $this->get($thread->url())
        ->assertSee('<link rel="canonical" href="'.url($thread->url()).'">', false);
});

it('keeps threads of non-public forums out of the index', function () {
    $forum = forumReadTestForum(['access' => ForumAccess::Moderators]);
    $thread = forumReadTestThread($forum, 1);

    $this->actingAs(User::factory()->withRole('admin')->create())->get($thread->url())
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('reserves the forum prefix and links the forum in the community navigation and on the home page', function () {
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Willkommen.</p>']);

    expect(Page::RESERVED_SLUGS)->toContain('forum')
        ->and(RedirectResolver::SITE_PREFIXES)->toContain('forum')
        ->and(config('stvc.community.nav.0.label'))->toBe('Forum');

    $this->get('/forum')->assertOk()->assertSee('<a href="/forum" aria-current="page" class="community-nav-link">Forum</a>', false);
    $this->get('/')->assertSee('data-test="community-forum"', false)->assertSeeText('Zum Forum');
});

it('escapes titles, names and descriptions', function () {
    $forum = forumReadTestForum(['name' => xss(), 'description' => xss()]);
    $thread = forumReadTestThread($forum, 1, ['title' => xss()]);

    assertEscaped($this->get('/forum'));
    assertEscaped($this->get('/forum/'.$forum->slug));
    assertEscaped($this->get($thread->url()));
});
