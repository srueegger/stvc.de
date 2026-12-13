<?php

use App\Forum\ForumCounters;
use App\Forum\ForumSlug;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('starts new ids far above the legacy ids', function () {
    $category = ForumCategory::factory()->create();
    $forum = Forum::factory()->create();
    $thread = ForumThread::factory()->create();
    $post = ForumPost::factory()->create();

    expect($category->id)->toBeGreaterThanOrEqual(1_000)
        ->and($forum->id)->toBeGreaterThanOrEqual(1_000)
        ->and($thread->id)->toBeGreaterThanOrEqual(100_000)
        ->and($post->id)->toBeGreaterThanOrEqual(1_000_000);
});

it('keeps an explicit legacy id', function () {
    ForumPost::factory()->create(['id' => 42, 'is_legacy' => true]);

    expect(ForumPost::query()->find(42))->not->toBeNull();
});

it('never hands out a reserved or taken forum slug', function () {
    expect(ForumSlug::for('Thema'))->not->toBe('thema')
        ->and(ForumSlug::for('Neues Thema'))->not->toBe('neues-thema');

    Forum::factory()->create(['slug' => 'raumschiffe']);

    expect(ForumSlug::for('Raumschiffe'))->toBe('raumschiffe-1')
        ->and(ForumSlug::for('Holodeck'))->toBe('holodeck')
        ->and(ForumSlug::for('!!!'))->not->toBe('');
});

it('counts only visible posts of a thread and remembers the latest one', function () {
    $thread = ForumThread::factory()->create();
    $first = ForumPost::factory()->for($thread, 'thread')->create(['created_at' => now()->subDays(3)]);
    $latest = ForumPost::factory()->for($thread, 'thread')->create(['created_at' => now()->subDays(2)]);
    ForumPost::factory()->for($thread, 'thread')->hidden()->create(['created_at' => now()->subDay()]);
    ForumPost::factory()->for($thread, 'thread')->create(['created_at' => now()])->delete();

    ForumCounters::thread($thread);

    $thread->refresh();
    expect($thread->posts_count)->toBe(2)
        ->and($thread->last_post_id)->toBe($latest->id)
        ->and($thread->last_posted_at?->timestamp)->toBe($latest->created_at->timestamp)
        ->and($first->id)->not->toBe($latest->id);
});

it('counts listed threads and visible posts of a forum', function () {
    $forum = Forum::factory()->create();
    $thread = ForumThread::factory()->for($forum)->create();
    $other = ForumThread::factory()->for($forum)->create();
    ForumPost::factory()->for($thread, 'thread')->create(['created_at' => now()->subDay()]);
    $latest = ForumPost::factory()->for($other, 'thread')->create(['created_at' => now()]);
    $deleted = ForumThread::factory()->for($forum)->create();
    ForumPost::factory()->for($deleted, 'thread')->create(['created_at' => now()->addMinute()]);
    $deleted->delete();

    ForumCounters::thread($thread);
    ForumCounters::thread($other);
    ForumCounters::forum($forum);

    $forum->refresh();
    expect($forum->threads_count)->toBe(2)
        ->and($forum->posts_count)->toBe(2)
        ->and($forum->last_post_id)->toBe($latest->id);
});

it('takes the forum counters from the listed threads, with the same result as from the posts', function () {
    $forum = Forum::factory()->create();
    $at = now()->subHour();
    $a = ForumThread::factory()->for($forum)->create();
    $b = ForumThread::factory()->for($forum)->create();
    $merged = ForumThread::factory()->for($forum)->create(['merged_into_id' => $a->id]);
    ForumPost::factory()->for($a, 'thread')->create(['created_at' => $at->copy()->subDay()]);
    // Same time in two threads: the higher id wins, as before.
    ForumPost::factory()->for($a, 'thread')->create(['created_at' => $at]);
    ForumPost::factory()->for($b, 'thread')->create(['created_at' => $at]);
    ForumPost::factory()->for($b, 'thread')->hidden()->create(['created_at' => $at->copy()->addMinute()]);
    ForumPost::factory()->for($merged, 'thread')->create(['created_at' => $at->copy()->addMinutes(2)]);
    ForumThread::factory()->for($forum)->create();

    foreach (ForumThread::query()->where('forum_id', $forum->id)->get() as $thread) {
        ForumCounters::thread($thread);
    }

    // The former computation over all posts of the forum.
    $expected = ForumPost::query()
        ->whereIn('thread_id', ForumThread::query()->listed()->where('forum_id', $forum->id)->select('id'))
        ->where('is_hidden', false)
        ->orderByDesc('created_at')->orderByDesc('id')
        ->value('id');

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    ForumCounters::forum($forum);

    $forum->refresh();
    expect($forum->last_post_id)->toBe($expected)
        ->and($forum->threads_count)->toBe(3)
        ->and($forum->posts_count)->toBe(3)
        ->and(collect($queries)->filter(fn (string $sql): bool => str_contains($sql, 'forum_posts'))->all())->toBe([]);

    $forum->forceFill(['last_post_id' => null, 'threads_count' => 0, 'posts_count' => 0])->saveQuietly();
    ForumCounters::rebuildAll();

    expect($forum->refresh()->last_post_id)->toBe($expected)
        ->and($forum->threads_count)->toBe(3)
        ->and($forum->posts_count)->toBe(3);
});

it('rebuilds all counters with the same result', function () {
    $forum = Forum::factory()->create();
    $thread = ForumThread::factory()->for($forum)->create();
    $empty = ForumThread::factory()->for($forum)->create(['posts_count' => 9, 'last_post_id' => 123]);
    ForumPost::factory()->for($thread, 'thread')->create(['created_at' => now()->subDay()]);
    $latest = ForumPost::factory()->for($thread, 'thread')->create(['created_at' => now()]);
    ForumPost::factory()->for($thread, 'thread')->hidden()->create(['created_at' => now()->addMinute()]);

    ForumCounters::rebuildAll();

    expect($thread->refresh()->posts_count)->toBe(2)
        ->and($thread->last_post_id)->toBe($latest->id)
        ->and($empty->refresh()->posts_count)->toBe(0)
        ->and($empty->last_post_id)->toBeNull()
        ->and($empty->last_posted_at)->toBeNull()
        ->and($forum->refresh()->threads_count)->toBe(2)
        ->and($forum->posts_count)->toBe(2)
        ->and($forum->last_post_id)->toBe($latest->id);
});

it('follows merged threads to the final target and stops on a cycle', function () {
    $c = ForumThread::factory()->create();
    $b = ForumThread::factory()->create(['merged_into_id' => $c->id]);
    $a = ForumThread::factory()->create(['merged_into_id' => $b->id]);

    expect($a->finalTarget()->id)->toBe($c->id)
        ->and($c->finalTarget()->id)->toBe($c->id);

    $x = ForumThread::factory()->create();
    $y = ForumThread::factory()->create(['merged_into_id' => $x->id]);
    $x->update(['merged_into_id' => $y->id]);

    expect($x->finalTarget()->id)->toBeIn([$x->id, $y->id]);
});

it('lists only threads that are neither deleted nor merged', function () {
    $listed = ForumThread::factory()->create();
    ForumThread::factory()->create(['merged_into_id' => $listed->id]);
    ForumThread::factory()->create()->delete();

    expect(ForumThread::query()->listed()->pluck('id')->all())->toBe([$listed->id]);
});

it('builds thread and post urls', function () {
    $thread = ForumThread::factory()->create(['title' => 'Warp-Kern im Test']);
    $post = ForumPost::factory()->for($thread, 'thread')->create();

    expect($thread->url())->toBe("/forum/thema/{$thread->id}-warp-kern-im-test")
        ->and($thread->url(1))->toBe("/forum/thema/{$thread->id}-warp-kern-im-test")
        ->and($thread->url(3))->toBe("/forum/thema/{$thread->id}-warp-kern-im-test?page=3")
        ->and($post->url())->toBe("/forum/beitrag/{$post->id}");
});

it('uses the forum points per post unless the thread overrides them', function () {
    $forum = Forum::factory()->create(['points_per_post' => 50]);

    expect(ForumThread::factory()->for($forum)->create()->effectivePointsPerPost())->toBe(50)
        ->and(ForumThread::factory()->for($forum)->create(['points_per_post' => 10])->effectivePointsPerPost())->toBe(10);
});

it('labels the author for all four cases', function () {
    $member = User::factory()->create(['name' => 'forumTestNick']);
    $anonymized = User::factory()->anonymized()->create();

    $hidden = ForumPost::factory()->create(['author_id' => $member->id, 'author_hidden' => true]);
    $gone = ForumPost::factory()->create(['author_id' => $anonymized->id]);
    $normal = ForumPost::factory()->create(['author_id' => $member->id]);
    $guest = ForumPost::factory()->guest('forumTestGast')->create();

    expect($hidden->authorLabel())->toBe('Anonymes Mitglied')
        ->and($hidden->authorProfileUrl())->toBeNull()
        ->and($gone->authorLabel())->toBe(User::ANONYMIZED_NAME)
        ->and($gone->authorProfileUrl())->toBeNull()
        ->and($normal->authorLabel())->toBe('forumTestNick')
        ->and($normal->authorProfileUrl())->toBe($member->profileUrl())
        ->and($guest->authorLabel())->toBe('forumTestGast')
        ->and($guest->authorProfileUrl())->toBeNull();
});

it('adds the forum columns to users', function () {
    $user = User::factory()->create()->refresh();

    expect($user->forum_notifications)->toBeTrue()
        ->and($user->forum_marked_read_at)->toBeNull()
        ->and($user->forum_legacy_subscriptions_imported_at)->toBeNull();
});
