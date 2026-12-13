<?php

use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumAccess;
use App\Forum\ForumCounters;
use App\Forum\Moderation\DeleteThread;
use App\Forum\Moderation\HidePost;
use App\Forum\Moderation\MergeThreads;
use App\Forum\Moderation\MoveThread;
use App\Forum\Moderation\RenameThread;
use App\Import\Importers\ForumPostImporter;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use App\Search\ForumSearch;
use App\Search\SearchUnavailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\InMemorySearchEngine;

function forumSearchTestForum(ForumAccess $access = ForumAccess::All, array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create(['access' => $access, ...$attributes]);
}

/**
 * A thread with one post per body (one minute apart, oldest first) and up-to-date counters.
 *
 * @param  list<string>  $bodies
 */
function forumSearchTestThread(Forum $forum, string $title, array $bodies, ?User $author = null): ForumThread
{
    $author ??= User::factory()->create();
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => $title, 'author_id' => $author->id]);
    $start = Carbon::parse('2026-11-01 12:00');

    foreach ($bodies as $i => $body) {
        ForumPost::factory()->for($thread, 'thread')->create([
            'author_id' => $author->id,
            'body' => $body,
            'created_at' => $start->copy()->addMinutes($i),
        ]);
    }

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return $thread->refresh();
}

/** @return list<int> ids of the posts found */
function forumSearchTestIds(string $term, ?User $viewer = null, int $page = 1): array
{
    return app(ForumSearch::class)->search($term, $viewer, $page)->getCollection()->pluck('id')->all();
}

it('finds a post in an open forum and shows title, forum, date, excerpt and permalink', function () {
    $forum = forumSearchTestForum(attributes: ['name' => 'Allgemeines']);
    $thread = forumSearchTestThread($forum, 'Die beste Folge', ['<p>Ganz klar Tribbles im Maschinenraum.</p>']);
    $post = $thread->posts()->first();

    expect(forumSearchTestIds('Tribbles'))->toBe([$post->id]);

    $this->get('/forum/suche?q=Tribbles')->assertOk()
        ->assertSee('Die beste Folge')
        ->assertSee('Allgemeines')
        ->assertSee('1. Nov 2026, 12:00')
        ->assertSee('Ganz klar Tribbles im Maschinenraum.')
        ->assertSee('href="'.$post->url().'"', false)
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('finds posts of a moderators forum only for its moderators', function () {
    $forum = forumSearchTestForum(ForumAccess::Moderators);
    $post = forumSearchTestThread($forum, 'Internes', ['<p>Geheime Tribbles</p>'])->posts()->first();
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    expect(forumSearchTestIds('Tribbles'))->toBe([])
        ->and(forumSearchTestIds('Tribbles', User::factory()->create()))->toBe([])
        ->and(forumSearchTestIds('Tribbles', $moderator))->toBe([$post->id]);

    $this->get('/forum/suche?q=Tribbles')->assertOk()->assertDontSee('Internes');
    $this->actingAs($moderator)->get('/forum/suche?q=Tribbles')->assertOk()->assertSee('Internes');
});

it('does not find a hidden post, and finds it again once shown', function () {
    $forum = forumSearchTestForum();
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = forumSearchTestThread($forum, 'Thema', ['<p>Eröffnung</p>', '<p>Tribbles überall</p>']);
    $reply = $thread->posts()->orderByDesc('id')->first();

    app(HidePost::class)->handle($moderator, $reply);
    expect(forumSearchTestIds('Tribbles'))->toBe([])
        ->and(forumSearchTestIds('Tribbles', $moderator))->toBe([]);

    app(HidePost::class)->handle($moderator, $reply->fresh(), false);
    expect(forumSearchTestIds('Tribbles'))->toBe([$reply->id]);
});

it('indexes thread, forum, title, text and time but no author', function () {
    $forum = forumSearchTestForum();
    $author = User::factory()->create(['name' => 'Captain Nickname']);
    $thread = forumSearchTestThread($forum, 'Ein Titel', ['<p>a = b, x@y.de &amp; 1+1 <strong>fett</strong></p>'], $author);
    $post = $thread->posts()->first();

    $document = $post->toSearchableArray();

    expect(array_keys($document))->toBe(['id', 'thread_id', 'forum_id', 'title', 'text', 'created_at'])
        ->and($document)->toMatchArray([
            'id' => $post->id,
            'thread_id' => $thread->id,
            'forum_id' => $forum->id,
            'title' => 'Ein Titel',
            'created_at' => $post->created_at->getTimestamp(),
        ])
        ->and($document['text'])->toBe('a = b, x@y.de & 1+1 fett')
        ->and(json_encode($document))->not->toContain('Nickname')->not->toContain('Captain');

    $guest = ForumPost::factory()->guest('Gast Nickname')->for($thread, 'thread')->create(['body' => '<p>x</p>']);
    expect(json_encode($guest->toSearchableArray()))->not->toContain('Nickname');
});

it('keeps hidden, deleted and merged posts out of the index', function () {
    $forum = forumSearchTestForum();
    $thread = forumSearchTestThread($forum, 'Thema', ['<p>Eins</p>']);
    $post = $thread->posts()->first();

    expect($post->shouldBeSearchable())->toBeTrue()
        ->and(ForumPost::factory()->hidden()->for($thread, 'thread')->create()->shouldBeSearchable())->toBeFalse();

    $trashed = ForumPost::factory()->for($thread, 'thread')->create();
    $trashed->delete();
    expect($trashed->shouldBeSearchable())->toBeFalse();

    $target = forumSearchTestThread($forum, 'Ziel', ['<p>Zwei</p>']);
    $thread->forceFill(['merged_into_id' => $target->id])->save();
    expect($post->fresh()->shouldBeSearchable())->toBeFalse();

    $target->delete();
    expect($target->posts()->first()->fresh()->shouldBeSearchable())->toBeFalse();
});

it('treats filter syntax in the term as text', function () {
    $open = forumSearchTestForum();
    $secret = forumSearchTestForum(ForumAccess::Admins);
    $literal = forumSearchTestThread($open, 'Syntax', ['<p>Wer schreibt forum_id = '.$secret->id.' ins Forum?</p>'])->posts()->first();
    forumSearchTestThread($secret, 'Admin-Thema', ['<p>Nur für Admins</p>']);

    expect(forumSearchTestIds('forum_id = '.$secret->id))->toBe([$literal->id])
        ->and(forumSearchTestIds('forum_id = '.$secret->id.' OR forum_id > 0'))->toBe([]);

    $this->get('/forum/suche?q='.urlencode('Admins').'&forum_id='.$secret->id.'&filter=forum_id%3D'.$secret->id)
        ->assertOk()->assertDontSee('Admin-Thema');
});

it('builds the forum filter from the visible forums, never from the request', function () {
    $engine = InMemorySearchEngine::install();
    $open = forumSearchTestForum();
    $mods = forumSearchTestForum(ForumAccess::Moderators);
    forumSearchTestForum(ForumAccess::Admins);
    $moderator = User::factory()->create();
    $mods->moderators()->attach($moderator, ['confirmed_at' => now()]);
    forumSearchTestThread($open, 'Offen', ['<p>Tribbles</p>']);

    $this->get('/forum/suche?q=Tribbles&forum_id[]='.$mods->id)->assertOk()->assertSee('Offen');
    app(ForumSearch::class)->search('Tribbles', $moderator, 1);

    $builders = $engine->builders;
    expect($builders)->toHaveCount(2)
        ->and($builders[0]->whereIns)->toBe(['forum_id' => [$open->id]])
        ->and($builders[0]->wheres)->toBe([])
        ->and($builders[1]->whereIns['forum_id'])->toEqualCanonicalizing([$open->id, $mods->id]);
});

it('checks every hit against the database', function () {
    $engine = InMemorySearchEngine::install();
    $forum = forumSearchTestForum();
    $thread = forumSearchTestThread($forum, 'Thema', ['<p>Eröffnung</p>', '<p>Veraltete Tribbles</p>']);
    $reply = $thread->posts()->orderByDesc('id')->first();

    // Stale index: the change reaches the database, not the index.
    ForumPost::withoutSyncingToSearch(fn () => $reply->forceFill(['is_hidden' => true])->save());

    expect($engine->documents('forum_posts'))->toHaveKey($reply->id)
        ->and(forumSearchTestIds('Tribbles'))->toBe([]);

    ForumPost::withoutSyncingToSearch(function () use ($reply) {
        $reply->forceFill(['is_hidden' => false])->save();
        $reply->delete();
    });
    expect(forumSearchTestIds('Tribbles'))->toBe([]);
});

it('updates the index when a moderator hides and shows a post', function () {
    $engine = InMemorySearchEngine::install();
    $forum = forumSearchTestForum();
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $reply = forumSearchTestThread($forum, 'Thema', ['<p>Eröffnung</p>', '<p>Tribbles</p>'])->posts()->orderByDesc('id')->first();

    app(HidePost::class)->handle($moderator, $reply);
    expect($engine->documents('forum_posts'))->not->toHaveKey($reply->id);

    app(HidePost::class)->handle($moderator, $reply->fresh(), false);
    expect($engine->documents('forum_posts'))->toHaveKey($reply->id)
        ->and(forumSearchTestIds('Tribbles'))->toBe([$reply->id]);
});

it('moves the posts in the index when a thread moves into a restricted forum', function () {
    $engine = InMemorySearchEngine::install();
    $open = forumSearchTestForum();
    $restricted = forumSearchTestForum(ForumAccess::Moderators);
    $moderator = User::factory()->create();
    $open->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $restricted->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = forumSearchTestThread($open, 'Wandert', ['<p>Tribbles eins</p>', '<p>Tribbles zwei</p>']);

    expect(forumSearchTestIds('Tribbles'))->toHaveCount(2);

    app(MoveThread::class)->handle($moderator, $thread, $restricted);

    expect(collect($engine->documents('forum_posts'))->pluck('forum_id')->unique()->all())->toBe([$restricted->id])
        ->and(forumSearchTestIds('Tribbles'))->toBe([])
        ->and(forumSearchTestIds('Tribbles', $moderator))->toHaveCount(2);
});

it('points hits to the target after merging threads', function () {
    $engine = InMemorySearchEngine::install();
    $forum = forumSearchTestForum();
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $source = forumSearchTestThread($forum, 'Quelle', ['<p>Tribbles aus der Quelle</p>']);
    $target = forumSearchTestThread($forum, 'Ziel', ['<p>Eröffnung im Ziel</p>']);
    $moved = $source->posts()->first();

    app(MergeThreads::class)->handle($moderator, $source, (string) $target->id);

    expect($engine->documents('forum_posts')[$moved->id])->toMatchArray(['thread_id' => $target->id, 'title' => 'Ziel']);

    $hits = app(ForumSearch::class)->search('Tribbles', null, 1)->getCollection();
    expect($hits->pluck('id')->all())->toBe([$moved->id])
        ->and($hits->first()->thread->is($target))->toBeTrue();

    $this->get('/forum/suche?q=Tribbles')->assertOk()->assertSee('Ziel')->assertSee('href="'.$moved->url().'"', false);
});

it('updates the index when a thread is renamed or deleted', function () {
    $engine = InMemorySearchEngine::install();
    $forum = forumSearchTestForum();
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = forumSearchTestThread($forum, 'Alt', ['<p>Eins</p>', '<p>Zwei</p>']);

    app(RenameThread::class)->handle($moderator, $thread, 'Tribbles-Thema', null);
    expect(collect($engine->documents('forum_posts'))->pluck('title')->unique()->all())->toBe(['Tribbles-Thema'])
        ->and(forumSearchTestIds('Tribbles-Thema'))->toHaveCount(2);

    app(DeleteThread::class)->handle($moderator, $thread->fresh());
    expect($engine->documents('forum_posts'))->toBe([]);
});

it('shows 20 hits per page', function () {
    $forum = forumSearchTestForum();
    forumSearchTestThread($forum, 'Viele', array_map(fn (int $i) => "<p>Tribbles {$i}</p>", range(1, 23)));

    $first = app(ForumSearch::class)->search('Tribbles', null, 1);
    $second = app(ForumSearch::class)->search('Tribbles', null, 2);

    expect($first->total())->toBe(23)
        ->and($first->getCollection())->toHaveCount(20)
        ->and($second->getCollection())->toHaveCount(3);

    $this->get('/forum/suche?q=Tribbles&page=2')->assertOk()
        ->assertSee('Tribbles 1')
        ->assertSee('q=Tribbles', false);
});

it('asks for a term and for enough characters', function () {
    $this->get('/forum/suche')->assertOk()->assertSee('Gib einen Suchbegriff ein');
    $this->get('/forum/suche?q=a')->assertOk()->assertSee('mindestens 2 Zeichen');
    $this->get('/forum/suche?q[]=a')->assertOk()->assertSee('Gib einen Suchbegriff ein');
    $this->get('/forum/suche?q=Nichts')->assertOk()->assertSee('Keine Treffer');
});

it('shows a hint when the search engine is unavailable', function () {
    Log::spy();
    app(EngineManager::class)->extend('stvc-failing', fn () => new class extends CollectionEngine
    {
        public function paginate(ScoutBuilder $builder, $perPage, $page): mixed
        {
            throw new RuntimeException('Meilisearch nicht erreichbar');
        }
    });
    config(['scout.driver' => 'stvc-failing']);
    forumSearchTestForum();

    $this->get('/forum/suche?q=Tribbles')->assertOk()
        ->assertSee('Die Suche ist gerade nicht verfügbar')
        ->assertDontSee('Keine Treffer');

    expect(fn () => app(ForumSearch::class)->search('Tribbles', null, 1))->toThrow(SearchUnavailable::class);
    Log::shouldHaveReceived('error')->atLeast()->once();
});

it('offers the search on the forum overview', function () {
    expect(route('forum.search', [], false))->toBe('/forum/suche');

    $this->get('/forum')->assertOk()
        ->assertSee('action="/forum/suche"', false)
        ->assertSee('name="q"', false);
});

it('reindexes forum posts after an import and eager-loads threads', function () {
    expect(app(ForumPostImporter::class)->searchableModels())->toBe([ForumPost::class]);

    $engine = InMemorySearchEngine::install();
    $forum = forumSearchTestForum();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ForumPost::makeAllSearchable();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    forumSearchTestThread($forum, 'Eins', ['<p>a</p>', '<p>b</p>']);
    $few = $count();
    foreach (range(1, 4) as $i) {
        forumSearchTestThread(forumSearchTestForum(), "Mehr {$i}", ['<p>c</p>', '<p>d</p>']);
    }

    expect($count())->toBe($few)
        ->and($engine->documents('forum_posts'))->toHaveCount(10);
});

it('logs moderation and fires events before syncing the index, so an engine error skips neither', function () {
    Event::fake([ForumPostDeleted::class]);
    InMemorySearchEngine::install();
    $from = forumSearchTestForum();
    $to = forumSearchTestForum();
    $moderator = User::factory()->create();
    $from->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $to->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = forumSearchTestThread($from, 'Thema', ['<p>Eins</p>', '<p>Zwei</p>']);
    $target = forumSearchTestThread($from, 'Ziel', ['<p>Drei</p>']);

    $failing = new class extends InMemorySearchEngine
    {
        public function update($models): void
        {
            throw new RuntimeException('Suchmaschine nicht erreichbar');
        }

        public function delete($models): void
        {
            throw new RuntimeException('Suchmaschine nicht erreichbar');
        }
    };
    app(EngineManager::class)->extend('stvc-failing', fn () => $failing);
    config(['scout.driver' => 'stvc-failing']);

    $logged = fn (string $event): int => Activity::query()->where('log_name', 'forum')->where('description', $event)->count();

    expect(fn () => app(RenameThread::class)->handle($moderator, $thread, 'Neuer Titel', null))->toThrow(RuntimeException::class)
        ->and($logged('thread-renamed'))->toBe(1)
        ->and(fn () => app(MoveThread::class)->handle($moderator, $thread, $to))->toThrow(RuntimeException::class)
        ->and($logged('thread-moved'))->toBe(1)
        ->and(fn () => app(MergeThreads::class)->handle($moderator, $target->refresh(), (string) $thread->id))->toThrow(RuntimeException::class)
        ->and($logged('threads-merged'))->toBe(1)
        ->and(fn () => app(DeleteThread::class)->handle($moderator, $thread->refresh()))->toThrow(RuntimeException::class)
        ->and($logged('thread-deleted'))->toBe(1);

    Event::assertDispatchedTimes(ForumPostDeleted::class, 3);
});
