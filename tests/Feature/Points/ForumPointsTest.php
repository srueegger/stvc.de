<?php

use App\Forum\Actions\AnonymizeOwnPosts;
use App\Forum\Actions\CreateReply;
use App\Forum\Actions\CreateThread;
use App\Forum\Actions\DeleteOwnPost;
use App\Forum\Events\ForumPostDeleted;
use App\Forum\Moderation\DeletePost;
use App\Forum\Moderation\DeleteThread;
use App\Forum\Moderation\HidePost;
use App\Forum\Moderation\MergePosts;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\PointTransaction;
use App\Models\User;
use App\Points\PointReason;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

afterEach(fn () => Carbon::setTestNow());

function forumPointsForum(int $points = 50): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create(['points_per_post' => $points]);
}

function forumPointsThread(Forum $forum, ?int $perPost = null): ForumThread
{
    $thread = ForumThread::factory()->for($forum)->createQuietly(['points_per_post' => $perPost]);
    // Erster Beitrag ohne Punkte: weder er noch das Thema verschwinden durch Loeschen der Antworten.
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => User::factory()->create()->id, 'created_at' => now()->subDay()]);

    return $thread;
}

function forumPointsModerator(Forum $forum): User
{
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    return $moderator;
}

function forumPointsReply(User $author, ForumThread $thread): ForumPost
{
    RateLimiter::clear('forum-reply:'.$author->id);

    return app(CreateReply::class)->handle($author, $thread, '<p>Antwort</p>');
}

it('a reply earns the thread value', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0]);
    $thread = forumPointsThread(forumPointsForum(50), 75);

    $post = forumPointsReply($member, $thread);

    $transaction = PointTransaction::query()->sole();
    expect($member->fresh()->points)->toBe(75)
        ->and($transaction->reason)->toBe(PointReason::ForumPost)
        ->and($transaction->subject_id)->toBe($post->id)
        ->and($transaction->user_id)->toBe($member->id);
});

it('a new thread earns the forum value', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0]);
    $forum = forumPointsForum(60);

    app(CreateThread::class)->handle($member, $forum, 'Ein Thema', null, '<p>Text</p>');

    expect($member->fresh()->points)->toBe(60)
        ->and(PointTransaction::query()->count())->toBe(1);
});

it('deleting a post by its author or a moderator reverses exactly the booked amount', function () {
    // Happy Hour: 50 Basis werden 100 gebucht.
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'Europe/Berlin'));
    $forum = forumPointsForum(50);
    $thread = forumPointsThread($forum);
    $moderator = forumPointsModerator($forum);

    $author = User::factory()->create(['points' => 0]);
    $own = forumPointsReply($author, $thread);
    expect($author->fresh()->points)->toBe(100);

    app(DeleteOwnPost::class)->handle($author, $own);
    expect($author->fresh()->points)->toBe(0);

    $other = User::factory()->create(['points' => 0]);
    forumPointsReply($other, $thread);
    $second = forumPointsReply($other, $thread);
    expect($other->fresh()->points)->toBe(200);

    app(DeletePost::class)->handle($moderator, $second);
    expect($other->fresh()->points)->toBe(100)
        ->and(PointTransaction::where('reason', PointReason::Reversal->value)->count())->toBe(2);
});

it('a post booked with zero because of the limit costs nothing on delete', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $forum = forumPointsForum(50);
    $thread = forumPointsThread($forum);
    $moderator = forumPointsModerator($forum);
    $member = User::factory()->create(['points' => 3000]);
    PointTransaction::factory()->create([
        'user_id' => $member->id, 'amount' => 2980, 'base_amount' => 2980, 'created_at' => now(),
    ]);

    forumPointsReply($member, $thread);
    $post = forumPointsReply($member, $thread);
    expect(PointTransaction::query()->count())->toBe(1);

    app(DeletePost::class)->handle($moderator, $post);

    expect($member->fresh()->points)->toBe(3000)
        ->and(PointTransaction::query()->count())->toBe(1);
});

it('deleting a legacy post deducts the thread value once', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $forum = forumPointsForum(50);
    $thread = forumPointsThread($forum, 40);
    $moderator = forumPointsModerator($forum);
    $member = User::factory()->create(['points' => 500]);
    $legacy = ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $member->id, 'is_legacy' => true]);

    app(DeletePost::class)->handle($moderator, $legacy);

    expect($member->fresh()->points)->toBe(460)
        ->and(PointTransaction::query()->count())->toBe(1);

    // Zweites Ereignis fuer denselben Beitrag bucht nichts mehr.
    event(new ForumPostDeleted($legacy, $moderator));
    expect($member->fresh()->points)->toBe(460);
});

it('deleting a thread reverses every post', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $forum = forumPointsForum(50);
    $moderator = forumPointsModerator($forum);
    $author = User::factory()->create(['points' => 0]);
    $replier = User::factory()->create(['points' => 0]);

    $thread = app(CreateThread::class)->handle($author, $forum, 'Zu loeschen', null, '<p>Text</p>');
    forumPointsReply($replier, $thread);
    expect($author->fresh()->points)->toBe(50)->and($replier->fresh()->points)->toBe(50);

    app(DeleteThread::class)->handle($moderator, $thread);

    expect($author->fresh()->points)->toBe(0)->and($replier->fresh()->points)->toBe(0);
});

it('hiding, merging and anonymizing do not change points', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $forum = forumPointsForum(50);
    $thread = forumPointsThread($forum);
    $moderator = forumPointsModerator($forum);
    $member = User::factory()->create(['points' => 0]);
    $a = forumPointsReply($member, $thread);
    $b = forumPointsReply($member, $thread);
    expect($member->fresh()->points)->toBe(100);

    app(HidePost::class)->handle($moderator, $a);
    expect($member->fresh()->points)->toBe(100);

    app(HidePost::class)->handle($moderator, $a, false);
    app(MergePosts::class)->handle($moderator, $thread, [$a->id, $b->id]);
    expect($member->fresh()->points)->toBe(100);

    app(AnonymizeOwnPosts::class)->handle($member);
    expect($member->fresh()->points)->toBe(100)
        ->and(PointTransaction::where('reason', PointReason::Reversal->value)->count())->toBe(0);
});

it('a rolled back reply books nothing', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0]);
    $thread = forumPointsThread(forumPointsForum(50));

    try {
        DB::transaction(function () use ($member, $thread): void {
            forumPointsReply($member, $thread);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(PointTransaction::query()->count())->toBe(0)
        ->and($member->fresh()->points)->toBe(0);
});
