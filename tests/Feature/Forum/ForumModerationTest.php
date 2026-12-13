<?php

use App\Forum\Actions\CreateReply;
use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumAccess;
use App\Forum\ForumCounters;
use App\Forum\Moderation\CloseThread;
use App\Forum\Moderation\DeletePost;
use App\Forum\Moderation\DeleteThread;
use App\Forum\Moderation\HidePost;
use App\Forum\Moderation\MergePosts;
use App\Forum\Moderation\MergeThreads;
use App\Forum\Moderation\MoveThread;
use App\Forum\Moderation\PinThread;
use App\Forum\Moderation\RenameThread;
use App\Livewire\Forum\EditPost;
use App\Livewire\Forum\ReplyForm;
use App\Livewire\Forum\ThreadModeration;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\ForumThreadRead;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/** A forum in its own category. */
function forumModerationTestForum(array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create($attributes);
}

/**
 * A thread with one post per given author (one minute apart, oldest first, starting at $start)
 * and up-to-date counters.
 *
 * @param  list<User>  $authors
 */
function forumModerationTestThread(Forum $forum, array $authors, ?DateTimeInterface $start = null, array $attributes = []): ForumThread
{
    $thread = ForumThread::factory()->for($forum)->createQuietly(['author_id' => $authors[0]->id, ...$attributes]);
    $start = Carbon::instance($start ?? now()->subDays(2));

    foreach ($authors as $i => $author) {
        ForumPost::factory()->for($thread, 'thread')->createQuietly([
            'author_id' => $author->id,
            'body' => '<p>Beitrag '.($i + 1).'</p>',
            'created_at' => $start->copy()->addMinutes($i),
        ]);
    }

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return $thread->refresh();
}

/** A verified member who moderates $forum. */
function forumModerationTestModerator(Forum $forum): User
{
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    return $moderator;
}

/** @return list<ForumPost> posts of the thread, oldest first */
function forumModerationTestPosts(ForumThread $thread): array
{
    return $thread->posts()->orderBy('created_at')->orderBy('id')->get()->all();
}

/** Latest activity of the forum log with this event name. */
function forumModerationTestActivity(string $event): ?Activity
{
    return Activity::query()->where('log_name', 'forum')->where('description', $event)->latest('id')->first();
}

it('offers members without rights no moderation at all', function () {
    $forum = forumModerationTestForum();
    $member = User::factory()->create();
    $thread = forumModerationTestThread($forum, [$member, User::factory()->create()]);
    [, $second] = forumModerationTestPosts($thread);

    $this->actingAs($member)->get($thread->url())
        ->assertOk()
        ->assertDontSee('data-test="thread-moderation"', false)
        ->assertDontSee('data-test="post-moderation"', false)
        ->assertDontSee('data-merge-post', false);
    $this->get($thread->url())->assertDontSee('fi-modal', false);

    Livewire::actingAs($member)->test(ThreadModeration::class, ['thread' => $thread])->assertForbidden();
    Livewire::actingAs($member)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $second])->assertForbidden();

    expect(fn () => app(HidePost::class)->handle($member, $second))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CloseThread::class)->handle($member, $thread))->toThrow(AuthorizationException::class)
        ->and($second->refresh()->is_hidden)->toBeFalse()
        ->and($thread->refresh()->is_closed)->toBeFalse();
});

it('lets the moderator of forum A do nothing in forum B', function () {
    $a = forumModerationTestForum();
    $b = forumModerationTestForum();
    $moderator = forumModerationTestModerator($a);
    $thread = forumModerationTestThread($b, [User::factory()->create(), User::factory()->create()]);
    [, $second] = forumModerationTestPosts($thread);

    $this->actingAs($moderator)->get($thread->url())->assertOk()->assertDontSee('data-test="thread-moderation"', false);
    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])->assertForbidden();

    expect(fn () => app(DeletePost::class)->handle($moderator, $second))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PinThread::class)->handle($moderator, $thread))->toThrow(AuthorizationException::class)
        ->and($second->refresh()->trashed())->toBeFalse();
});

it('shows the moderation menus to moderators of the forum', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create()]);

    $this->actingAs($moderator)->get($thread->url())
        ->assertOk()
        ->assertSee('data-test="thread-moderation"', false)
        ->assertSee('data-test="post-moderation"', false)
        ->assertSee('data-merge-post', false);
});

it('hides a post from guests, lowers the counters, logs it and shows it again', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create()]);
    [, $second] = forumModerationTestPosts($thread);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $second])
        ->assertActionHidden('unhidePost')
        ->callAction('hidePost')
        ->assertRedirect($second->url());

    expect($second->refresh()->is_hidden)->toBeTrue()
        ->and($second->locally_modified_at)->not->toBeNull()
        ->and($thread->refresh()->posts_count)->toBe(1)
        ->and($forum->refresh()->posts_count)->toBe(1);

    auth()->logout();
    $this->get($thread->url())->assertOk()->assertSee('Beitrag 1')->assertDontSee('Beitrag 2');

    $activity = forumModerationTestActivity('post-hidden');
    expect($activity)->not->toBeNull()
        ->and($activity->causer_id)->toBe($moderator->id)
        ->and($activity->subject_id)->toBe($second->id)
        ->and($activity->properties->all())->toBe(['post_id' => $second->id, 'thread_id' => $thread->id]);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $second->refresh()])
        ->assertActionHidden('hidePost')
        ->callAction('unhidePost');

    expect($second->refresh()->is_hidden)->toBeFalse()
        ->and($thread->refresh()->posts_count)->toBe(2)
        ->and(forumModerationTestActivity('post-unhidden'))->not->toBeNull();
});

it('neither hides nor deletes the first post of a thread', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create()]);
    [$first] = forumModerationTestPosts($thread);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $first])
        ->assertActionHidden('hidePost')
        ->assertActionHidden('deletePost')
        ->assertActionVisible('editPost');

    expect(fn () => app(HidePost::class)->handle($moderator, $first))->toThrow(ValidationException::class)
        ->and(fn () => app(DeletePost::class)->handle($moderator, $first))->toThrow(ValidationException::class)
        ->and($first->refresh()->is_hidden)->toBeFalse()
        ->and($first->trashed())->toBeFalse();
});

it('deletes a post with event, counters and log entry', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create(), User::factory()->create()]);
    [$first, $second] = forumModerationTestPosts($thread);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $second])
        ->callAction('deletePost')
        ->assertRedirect($first->url());

    $second = ForumPost::withTrashed()->find($second->id);
    expect($second->trashed())->toBeTrue()
        ->and($second->locally_modified_at)->not->toBeNull()
        ->and($thread->refresh()->posts_count)->toBe(2)
        ->and($forum->refresh()->posts_count)->toBe(2)
        ->and(forumModerationTestActivity('post-deleted')?->subject_id)->toBe($second->id);

    Event::assertDispatched(ForumPostDeleted::class, fn (ForumPostDeleted $e) => $e->post->is($second) && $e->by?->is($moderator));
});

it('lets a moderator edit a post with a moderation note', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $thread = forumModerationTestThread($forum, [$author, $author]);
    [, $second] = forumModerationTestPosts($thread);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $second])
        ->assertActionHasUrl('editPost', route('forum.posts.edit', $second, false));

    $this->actingAs($moderator)->get(route('forum.posts.edit', $second))->assertOk();

    Livewire::actingAs($moderator)->test(EditPost::class, ['post' => $second])
        ->set('data.body', '<p>Von der Moderation gekürzt</p><script>x</script>')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect($second->url());

    $second->refresh();
    expect($second->body)->toBe('<p>Von der Moderation gekürzt</p>')
        ->and($second->edited_by_id)->toBe($moderator->id)
        ->and($second->author_id)->toBe($author->id)
        ->and($second->locally_modified_at)->not->toBeNull()
        ->and(forumModerationTestActivity('post-edited')?->subject_id)->toBe($second->id);

    auth()->logout();
    $this->get($thread->url())->assertSee('Bearbeitet von der Moderation am');

    // Others still may not edit the post.
    Livewire::actingAs(User::factory()->create())->test(EditPost::class, ['post' => $second])->assertForbidden();
});

it('merges two posts of the same author without points deduction', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $other = User::factory()->create();
    $thread = forumModerationTestThread($forum, [$other, $author, $other, $author]);
    [, $early, , $late] = forumModerationTestPosts($thread);
    $createdAt = $early->created_at->toDateTimeString();

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->callAction('mergePosts', arguments: ['posts' => [$late->id, $early->id]])
        ->assertRedirect($early->url());

    $early->refresh();
    expect($early->body)->toBe('<p>Beitrag 2</p><hr /><p>Beitrag 4</p>')
        ->and($early->created_at->toDateTimeString())->toBe($createdAt)
        ->and($early->edited_at)->not->toBeNull()
        ->and($early->locally_modified_at)->not->toBeNull()
        ->and(ForumPost::query()->find($late->id))->toBeNull()
        ->and(ForumPost::withTrashed()->find($late->id)->locally_modified_at)->not->toBeNull()
        ->and($thread->refresh()->posts_count)->toBe(3);

    $activity = forumModerationTestActivity('posts-merged');
    expect($activity?->properties->all())->toBe(['post_id' => $early->id, 'merged_post_ids' => [$late->id], 'thread_id' => $thread->id]);

    Event::assertNotDispatched(ForumPostDeleted::class);
});

it('merges posts of the same guest author name', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create()]);
    $guest = fn (int $minutes) => ForumPost::factory()->for($thread, 'thread')->createQuietly([
        'author_id' => null, 'author_name' => 'Gast Reisender', 'body' => "<p>Gast {$minutes}</p>", 'created_at' => now()->subMinutes($minutes),
    ]);
    $a = $guest(5);
    $b = $guest(3);

    $merged = app(MergePosts::class)->handle($moderator, $thread, [$a->id, $b->id]);

    expect($merged->id)->toBe($a->id)->and($merged->body)->toBe('<p>Gast 5</p><hr /><p>Gast 3</p>');
});

it('refuses to merge posts of different authors, of another thread or a single post', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $thread = forumModerationTestThread($forum, [$author, User::factory()->create(), $author]);
    $otherThread = forumModerationTestThread($forum, [$author, $author]);
    [$first, $second, $third] = forumModerationTestPosts($thread);
    [, $foreign] = forumModerationTestPosts($otherThread);
    $merge = app(MergePosts::class);

    expect(fn () => $merge->handle($moderator, $thread, [$first->id, $second->id]))->toThrow(ValidationException::class)
        ->and(fn () => $merge->handle($moderator, $thread, [$third->id, $foreign->id]))->toThrow(ValidationException::class)
        ->and(fn () => $merge->handle($moderator, $thread, [$third->id]))->toThrow(ValidationException::class)
        ->and(fn () => $merge->handle($moderator, $thread, [$third->id, $third->id]))->toThrow(ValidationException::class);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->mountAction('mergePosts', ['posts' => [$first->id, $second->id]])
        ->assertMountedActionModalSee('nur Beiträge desselben Autors')
        ->callMountedAction();

    expect(ForumPost::query()->where('thread_id', $thread->id)->count())->toBe(3)
        ->and($first->refresh()->body)->toBe('<p>Beitrag 1</p>')
        ->and(forumModerationTestActivity('posts-merged'))->toBeNull();
});

it('merges a thread into another one by url: redirect, permalinks, subscriptions and counters', function () {
    $forum = forumModerationTestForum();
    $otherForum = forumModerationTestForum();
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $otherForum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $perPage = (int) config('stvc.forum.posts_per_page');

    $authors = User::factory()->count($perPage)->create()->all();
    $target = forumModerationTestThread($otherForum, $authors, now()->subDays(10));
    $source = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create()], now()->subDays(5));
    [$sourceFirst, $sourceSecond] = forumModerationTestPosts($source);
    ForumPost::withTrashed()->whereKey($sourceSecond->id)->first()->delete();
    $sourceSecond = ForumPost::withTrashed()->find($sourceSecond->id);
    ForumCounters::thread($source);

    $both = User::factory()->create();
    $onlySource = User::factory()->create();
    ForumSubscription::factory()->create(['user_id' => $both->id, 'thread_id' => $target->id, 'notify_by_email' => true]);
    ForumSubscription::factory()->create(['user_id' => $both->id, 'thread_id' => $source->id, 'notify_by_email' => false]);
    ForumSubscription::factory()->create(['user_id' => $onlySource->id, 'thread_id' => $source->id]);
    ForumThreadRead::factory()->create(['user_id' => $both->id, 'thread_id' => $source->id]);
    ForumThreadRead::factory()->create(['user_id' => $both->id, 'thread_id' => $target->id]);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $source])
        ->callAction('mergeThreads', data: ['target' => 'https://example.org'.$target->url()])
        ->assertRedirect($target->url());

    $source->refresh();
    expect($source->merged_into_id)->toBe($target->id)
        ->and($source->locally_modified_at)->not->toBeNull()
        ->and($source->posts_count)->toBe(0)
        ->and($target->refresh()->locally_modified_at)->not->toBeNull()
        ->and($target->posts_count)->toBe($perPage + 1)
        ->and($sourceFirst->refresh()->thread_id)->toBe($target->id)
        ->and($sourceFirst->locally_modified_at)->not->toBeNull()
        ->and(ForumPost::withTrashed()->find($sourceSecond->id)->thread_id)->toBe($target->id)
        ->and($forum->refresh()->threads_count)->toBe(0)
        ->and($forum->posts_count)->toBe(0)
        ->and($otherForum->refresh()->posts_count)->toBe($perPage + 1);

    $this->get($source->url())->assertStatus(301)->assertRedirect($target->url());
    // The moved post comes after the 20 older posts of the target: page 2.
    $this->get($sourceFirst->url())->assertRedirect($target->url(2).'#beitrag-'.$sourceFirst->id);

    expect(ForumSubscription::query()->where('thread_id', $source->id)->count())->toBe(0)
        ->and(ForumSubscription::query()->where('thread_id', $target->id)->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$both->id, $onlySource->id])->sort()->values()->all())
        ->and(ForumSubscription::query()->where('user_id', $both->id)->sole()->notify_by_email)->toBeTrue()
        ->and(ForumThreadRead::query()->where('thread_id', $source->id)->count())->toBe(0);

    $activity = forumModerationTestActivity('threads-merged');
    expect($activity?->properties->all())->toBe(['source_thread_id' => $source->id, 'target_thread_id' => $target->id]);
});

it('accepts the target thread by id and refuses itself, invisible and foreign targets', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $source = forumModerationTestThread($forum, [User::factory()->create()]);
    $foreign = forumModerationTestThread(forumModerationTestForum(), [User::factory()->create()]);
    $hidden = forumModerationTestThread(forumModerationTestForum(['access' => ForumAccess::Admins]), [User::factory()->create()]);
    $deleted = forumModerationTestThread($forum, [User::factory()->create()]);
    $deleted->delete();
    $merge = app(MergeThreads::class);

    foreach ([(string) $source->id, (string) $foreign->id, (string) $hidden->id, (string) $deleted->id, '999999999', 'irgendwas'] as $input) {
        expect(fn () => $merge->handle($moderator, $source, $input))->toThrow(ValidationException::class);
    }

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $source])
        ->callAction('mergeThreads', data: ['target' => (string) $foreign->id])
        ->assertHasFormErrors(['target']);

    expect($source->refresh()->merged_into_id)->toBeNull();

    $target = forumModerationTestThread($forum, [User::factory()->create()]);
    $merge->handle($moderator, $source, (string) $target->id);

    expect($source->refresh()->merged_into_id)->toBe($target->id);
});

it('moves a thread only into forums the moderator moderates, with correct counters', function () {
    $from = forumModerationTestForum();
    $to = forumModerationTestForum();
    $foreign = forumModerationTestForum();
    $moderator = forumModerationTestModerator($from);
    $to->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = forumModerationTestThread($from, [User::factory()->create(), User::factory()->create()]);
    forumModerationTestThread($from, [User::factory()->create()]);

    expect(fn () => app(MoveThread::class)->handle($moderator, $thread, $foreign))->toThrow(AuthorizationException::class)
        ->and($thread->refresh()->forum_id)->toBe($from->id);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->callAction('moveThread', data: ['forum' => $foreign->id])
        ->assertHasFormErrors(['forum']);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->callAction('moveThread', data: ['forum' => $to->id])
        ->assertRedirect($thread->url());

    expect($thread->refresh()->forum_id)->toBe($to->id)
        ->and($thread->locally_modified_at)->not->toBeNull()
        ->and($from->refresh()->threads_count)->toBe(1)
        ->and($from->posts_count)->toBe(1)
        ->and($to->refresh()->threads_count)->toBe(1)
        ->and($to->posts_count)->toBe(2)
        ->and(forumModerationTestActivity('thread-moved')?->properties->all())
        ->toBe(['thread_id' => $thread->id, 'from_forum_id' => $from->id, 'to_forum_id' => $to->id]);
});

it('closes a thread so members can no longer reply, and opens it again', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $member = User::factory()->create();
    $thread = forumModerationTestThread($forum, [User::factory()->create()]);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->assertActionHidden('openThread')
        ->callAction('closeThread');

    expect($thread->refresh()->is_closed)->toBeTrue()
        ->and($thread->locally_modified_at)->not->toBeNull()
        ->and($member->can('reply', $thread))->toBeFalse()
        ->and(fn () => app(CreateReply::class)->handle($member, $thread, '<p>Hallo</p>'))->toThrow(AuthorizationException::class)
        ->and(forumModerationTestActivity('thread-closed'))->not->toBeNull();

    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])->assertForbidden();

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->assertActionHidden('closeThread')
        ->callAction('openThread');

    expect($thread->refresh()->is_closed)->toBeFalse()
        ->and($member->can('reply', $thread))->toBeTrue()
        ->and(forumModerationTestActivity('thread-opened'))->not->toBeNull();
});

it('pins and unpins a thread', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create()]);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])->callAction('pinThread');
    expect($thread->refresh()->is_pinned)->toBeTrue()
        ->and(forumModerationTestActivity('thread-pinned'))->not->toBeNull();

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])->callAction('unpinThread');
    expect($thread->refresh()->is_pinned)->toBeFalse()
        ->and(forumModerationTestActivity('thread-unpinned'))->not->toBeNull();
});

it('renames a thread with title and description and validates them', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create()], attributes: ['title' => 'Alter Titel']);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->callAction('renameThread', data: ['title' => 'ab', 'description' => ''])
        ->assertHasFormErrors(['title']);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->callAction('renameThread', data: ['title' => '  Neuer   Titel ', 'description' => 'Worum es geht'])
        ->assertRedirect('/forum/thema/'.$thread->id.'-neuer-titel');

    $thread->refresh();
    expect($thread->title)->toBe('Neuer Titel')
        ->and($thread->description)->toBe('Worum es geht')
        ->and($thread->locally_modified_at)->not->toBeNull()
        ->and(forumModerationTestActivity('thread-renamed')?->properties->all())->toBe(['thread_id' => $thread->id]);

    expect(fn () => app(RenameThread::class)->handle($moderator, $thread, str_repeat('x', 121), null))->toThrow(ValidationException::class);
});

it('deletes a thread with all posts, one event per post, counters and log', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumModerationTestForum(['slug' => 'allgemeines']);
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create()]);
    forumModerationTestThread($forum, [User::factory()->create()]);
    $posts = forumModerationTestPosts($thread);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread])
        ->callAction('deleteThread')
        ->assertRedirect(route('forum.show', $forum, false));

    expect(ForumThread::withTrashed()->find($thread->id)->trashed())->toBeTrue()
        ->and(ForumThread::withTrashed()->find($thread->id)->locally_modified_at)->not->toBeNull()
        ->and(ForumPost::query()->where('thread_id', $thread->id)->count())->toBe(0)
        ->and(ForumPost::withTrashed()->where('thread_id', $thread->id)->whereNull('locally_modified_at')->count())->toBe(0)
        ->and($forum->refresh()->threads_count)->toBe(1)
        ->and($forum->posts_count)->toBe(1)
        ->and(forumModerationTestActivity('thread-deleted')?->subject_id)->toBe($thread->id);

    $this->get($thread->url())->assertNotFound();

    Event::assertDispatchedTimes(ForumPostDeleted::class, 2);
    foreach ($posts as $post) {
        Event::assertDispatched(ForumPostDeleted::class, fn (ForumPostDeleted $e) => $e->post->is($post) && $e->by?->is($moderator));
    }
});

it('logs only ids, never titles or contents', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $thread = forumModerationTestThread($forum, [$author, $author, $author], attributes: ['title' => 'Geheimer Titel']);
    [, $second, $third] = forumModerationTestPosts($thread);

    app(MergePosts::class)->handle($moderator, $thread, [$second->id, $third->id]);
    app(HidePost::class)->handle($moderator, $second->refresh());
    app(RenameThread::class)->handle($moderator, $thread, 'Noch geheimer', 'Beschreibung geheim');
    app(CloseThread::class)->handle($moderator, $thread);

    $logged = json_encode(Activity::query()->where('log_name', 'forum')->get(['description', 'properties'])->toArray());

    expect(Activity::query()->where('log_name', 'forum')->count())->toBe(4)
        ->and($logged)->not->toContain('geheim')
        ->and($logged)->not->toContain('Beitrag');
});

it('keeps moderated threads and posts on a re-import', function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);

    $time = 1_150_000_000;
    test()->legacyForumRow('kategorien', ['id' => 1, 'reihenfolge' => 1, 'kategoriename' => 'Allgemeines']);
    test()->legacyForumRow('foren', [
        'id' => 10, 'kategorie_id' => 1, 'reihenfolge' => 1, 'titel' => 'Technik', 'beschreibung' => '',
        'themenanzahl' => 0, 'beitragsanzahl' => 0, 'moderatoren' => 'raw:', 'umfragen_erlauben' => '0', 'exklusiv' => '0', 'spezial' => null,
    ]);

    foreach ([100, 101] as $threadId) {
        test()->legacyForumRow('themen', [
            'id' => $threadId, 'forum_id' => 10, 'titel' => "Thema {$threadId}", 'beschreibung' => '-', 'autor' => 'raw:altnick',
            'antworten' => 0, 'aufrufe' => 5, 'punkteproeintrag' => -1, 'erstellungszeit' => $time, 'aktiv' => 1, 'wichtig' => 0,
        ]);
    }

    foreach ([1000 => 100, 1001 => 100, 1002 => 100, 1010 => 101] as $postId => $threadId) {
        test()->legacyForumRow('beitraege', [
            'id' => $postId, 'thema_id' => $threadId, 'autor' => 'raw:altnick', 'betreff' => '', 'beitrag' => "Alt {$postId}",
            'zeit' => $time + $postId, 'editieren' => null, 'ersterbeitrag' => 0,
        ]);
    }

    $import = fn () => runImportersOnly(
        ['members', 'forum_structure', 'forum_threads', 'forum_posts', 'forum_subscriptions'],
        storage_path('framework/testing/forum-moderation-import.json'),
    );
    $import();

    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $thread = ForumThread::query()->findOrFail(100);

    app(RenameThread::class)->handle($admin, $thread, 'Moderiert', null);
    app(CloseThread::class)->handle($admin, $thread->refresh());
    app(HidePost::class)->handle($admin, ForumPost::query()->findOrFail(1001));
    app(MergeThreads::class)->handle($admin, ForumThread::query()->findOrFail(101), '100');

    DB::connection('legacy_forum')->table('themen')->update(['titel' => 'Neu', 'aktiv' => 1]);
    DB::connection('legacy_forum')->table('beitraege')->update(['beitrag' => 'Neu']);

    $import();

    $thread->refresh();
    expect($thread->title)->toBe('Moderiert')
        ->and($thread->is_closed)->toBeTrue()
        ->and(ForumPost::query()->findOrFail(1001)->is_hidden)->toBeTrue()
        ->and(ForumPost::query()->findOrFail(1001)->body)->toContain('Alt 1001')
        ->and(ForumPost::query()->findOrFail(1010)->thread_id)->toBe(100)
        ->and(ForumPost::query()->findOrFail(1010)->body)->toContain('Alt 1010')
        ->and(ForumThread::query()->findOrFail(101)->merged_into_id)->toBe(100)
        ->and(ForumThread::query()->findOrFail(101)->title)->toBe('Thema 101')
        ->and($thread->posts_count)->toBe(3);
});

it('refuses to merge hidden with visible posts in both directions', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $thread = forumModerationTestThread($forum, [User::factory()->create(), $author, $author, $author]);
    [, $early, $middle, $late] = forumModerationTestPosts($thread);
    $early->forceFill(['is_hidden' => true])->saveQuietly();
    $late->forceFill(['is_hidden' => true])->saveQuietly();
    $merge = app(MergePosts::class);

    // Hidden keeper, visible post merged in: the visible text would vanish.
    expect($merge->problem($thread, [$early->id, $middle->id]))->toBe(MergePosts::VISIBILITY_MESSAGE)
        // Visible keeper, hidden post merged in: the hidden text would become public.
        ->and($merge->problem($thread, [$middle->id, $late->id]))->toBe(MergePosts::VISIBILITY_MESSAGE)
        ->and(fn () => $merge->handle($moderator, $thread, [$middle->id, $late->id]))->toThrow(ValidationException::class)
        ->and($merge->problem($thread, [$early->id, $late->id]))->toBeNull()
        ->and(MergePosts::VISIBILITY_MESSAGE)->toBe('Ausgeblendete und sichtbare Beiträge lassen sich nicht zusammenfügen.');

    expect($middle->refresh()->body)->toBe('<p>Beitrag 3</p>')
        ->and($late->refresh()->trashed())->toBeFalse()
        ->and(forumModerationTestActivity('posts-merged'))->toBeNull();
});

it('fires no second ForumPostDeleted for a post that is already deleted', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create(), User::factory()->create()]);
    [, $second, $third] = forumModerationTestPosts($thread);

    // Trashed model (as Livewire rehydrates it): the policy refuses.
    $second->delete();
    expect(Gate::forUser($moderator)->allows('moderate', $second))->toBeFalse()
        ->and(fn () => app(DeletePost::class)->handle($moderator, $second))->toThrow(AuthorizationException::class);

    // Stale model of a post another moderator deleted meanwhile: nothing happens.
    $stale = ForumPost::query()->find($third->id);
    ForumPost::query()->find($third->id)->delete();
    app(DeletePost::class)->handle($moderator, $stale);

    Event::assertNotDispatched(ForumPostDeleted::class);
    expect(forumModerationTestActivity('post-deleted'))->toBeNull();
});

it('refuses a stale post menu once its post was merged into another one', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $thread = forumModerationTestThread($forum, [User::factory()->create(), $author, $author]);
    [, $keeper, $absorbed] = forumModerationTestPosts($thread);

    $menu = Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $thread, 'post' => $absorbed]);
    app(MergePosts::class)->handle($moderator, $thread, [$keeper->id, $absorbed->id]);

    $menu->callAction('deletePost')->assertForbidden();

    Event::assertNotDispatched(ForumPostDeleted::class);
});

it('refuses moderation of a deleted thread and deletes a thread only once', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $thread = forumModerationTestThread($forum, [User::factory()->create(), User::factory()->create()]);
    $stale = ForumThread::query()->find($thread->id);

    app(DeleteThread::class)->handle($moderator, $thread);
    Event::assertDispatchedTimes(ForumPostDeleted::class, 2);

    expect(Gate::forUser($moderator)->allows('moderate', $thread))->toBeFalse()
        ->and(fn () => app(DeleteThread::class)->handle($moderator, $thread))->toThrow(AuthorizationException::class);

    // A stale model of the deleted thread: no second round of events.
    app(DeleteThread::class)->handle($moderator, $stale);

    Event::assertDispatchedTimes(ForumPostDeleted::class, 2);
    expect(Activity::query()->where('log_name', 'forum')->where('description', 'thread-deleted')->count())->toBe(1);
});

it('leads permalinks of merged posts to the post they went into, as long as that one is visible', function () {
    $forum = forumModerationTestForum();
    $moderator = forumModerationTestModerator($forum);
    $author = User::factory()->create();
    $thread = forumModerationTestThread($forum, [User::factory()->create(), $author, $author, $author]);
    [, $keeper, $middle, $absorbed] = forumModerationTestPosts($thread);

    // Merged twice: $absorbed went into $middle, which went into $keeper later.
    app(MergePosts::class)->handle($moderator, $thread, [$middle->id, $absorbed->id]);
    app(MergePosts::class)->handle($moderator, $thread, [$keeper->id, $middle->id]);

    expect(ForumPost::withTrashed()->find($absorbed->id)->merged_into_post_id)->toBe($middle->id)
        ->and(ForumPost::withTrashed()->find($middle->id)->merged_into_post_id)->toBe($keeper->id)
        ->and($keeper->refresh()->merged_into_post_id)->toBeNull();

    $this->get($absorbed->url())->assertRedirect($thread->url().'#beitrag-'.$keeper->id);
    $this->get('/community/forum/beitragid-'.$absorbed->id.'.stvc')->assertStatus(301)->assertHeader('Location', url($keeper->url()));

    app(HidePost::class)->handle($moderator, $keeper);

    $this->get($absorbed->url())->assertNotFound();
    $this->get('/community/forum/beitragid-'.$absorbed->id.'.stvc')->assertStatus(302)->assertHeader('Location', url('/forum'));
    $this->actingAs($moderator)->get($absorbed->url())->assertRedirect($thread->url().'#beitrag-'.$keeper->id);
});
