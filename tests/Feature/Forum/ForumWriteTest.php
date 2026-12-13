<?php

use App\Forum\Actions\DeleteOwnPost;
use App\Forum\Events\ForumPostCreated;
use App\Forum\Events\ForumPostDeleted;
use App\Forum\ForumAccess;
use App\Forum\ForumCounters;
use App\Livewire\Forum\EditPost;
use App\Livewire\Forum\NewThread;
use App\Livewire\Forum\ReplyForm;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/** A forum in its own category. */
function forumWriteTestForum(array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create($attributes);
}

/**
 * A thread with one post per given author (one minute apart, oldest first) and up-to-date counters.
 *
 * @param  list<User>  $authors
 * @param  array<string, mixed>  $attributes
 */
function forumWriteTestThread(Forum $forum, array $authors, array $attributes = []): ForumThread
{
    $thread = ForumThread::factory()->for($forum)->createQuietly(['author_id' => $authors[0]->id, ...$attributes]);
    $start = now()->subMinutes(count($authors) + 10);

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
function forumWriteTestModerator(Forum $forum): User
{
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    return $moderator;
}

it('lets a verified member start a thread with first post, subscription, event and counters', function () {
    Event::fake([ForumPostCreated::class]);
    $forum = forumWriteTestForum(['slug' => 'allgemeines']);
    $member = User::factory()->create(['forum_notifications' => true]);

    Livewire::actingAs($member)->test(NewThread::class, ['forum' => $forum])
        ->set('title', '  Die beste Folge  ')
        ->set('description', 'Eure Meinung')
        ->set('data.body', '<p>Ganz klar <strong>Blink of an Eye</strong></p>')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(ForumThread::query()->first()->url());

    $thread = ForumThread::query()->sole();
    $post = ForumPost::query()->sole();

    expect($thread->title)->toBe('Die beste Folge')
        ->and($thread->description)->toBe('Eure Meinung')
        ->and($thread->author_id)->toBe($member->id)
        ->and($thread->forum_id)->toBe($forum->id)
        ->and($thread->posts_count)->toBe(1)
        ->and($thread->last_post_id)->toBe($post->id)
        ->and($post->thread_id)->toBe($thread->id)
        ->and($post->author_id)->toBe($member->id)
        ->and($post->body)->toBe('<p>Ganz klar <strong>Blink of an Eye</strong></p>')
        ->and($forum->refresh()->threads_count)->toBe(1)
        ->and($forum->posts_count)->toBe(1)
        ->and($forum->last_post_id)->toBe($post->id);

    $subscription = ForumSubscription::query()->sole();
    expect($subscription->user_id)->toBe($member->id)
        ->and($subscription->thread_id)->toBe($thread->id)
        ->and($subscription->notify_by_email)->toBeTrue();

    Event::assertDispatched(ForumPostCreated::class, fn (ForumPostCreated $event) => $event->post->is($post));
});

it('subscribes without mail when the member turned forum notifications off', function () {
    $forum = forumWriteTestForum();
    $member = User::factory()->create(['forum_notifications' => false]);

    Livewire::actingAs($member)->test(NewThread::class, ['forum' => $forum])
        ->set('title', 'Ohne Mail')
        ->set('data.body', '<p>Text</p>')
        ->call('create')
        ->assertHasNoErrors();

    expect(ForumSubscription::query()->sole()->notify_by_email)->toBeFalse();
});

it('validates title length and description', function () {
    $forum = forumWriteTestForum();

    Livewire::actingAs(User::factory()->create())->test(NewThread::class, ['forum' => $forum])
        ->set('title', ' ab ')
        ->set('description', str_repeat('x', 256))
        ->set('data.body', '<p>Text</p>')
        ->call('create')
        ->assertHasErrors(['title', 'description']);

    Livewire::actingAs(User::factory()->create())->test(NewThread::class, ['forum' => $forum])
        ->set('title', str_repeat('x', 121))
        ->set('data.body', '<p>Text</p>')
        ->call('create')
        ->assertHasErrors(['title']);

    expect(ForumThread::query()->count())->toBe(0);
});

it('shows the new thread page to members and sends guests to the login', function () {
    $forum = forumWriteTestForum(['slug' => 'allgemeines']);

    $this->get('/forum/allgemeines/neues-thema')->assertRedirect('/anmelden');

    $this->actingAs(User::factory()->create())
        ->get(route('forum.threads.create', $forum))
        ->assertOk()
        ->assertSee('Neues Thema');
});

it('refuses accounts that are not verified members', function () {
    $forum = forumWriteTestForum(['slug' => 'allgemeines']);

    // The member middleware sends an unconfirmed address to the confirmation page; the policy says 403.
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/forum/allgemeines/neues-thema')
        ->assertRedirect(route('verification.notice'));
    Livewire::actingAs(User::factory()->unverified()->create())
        ->test(NewThread::class, ['forum' => $forum])
        ->assertForbidden();
    $this->actingAs(User::factory()->anonymized()->create())
        ->get('/forum/allgemeines/neues-thema')
        ->assertForbidden();
});

it('hides forums the member may not see', function () {
    $forum = forumWriteTestForum(['slug' => 'intern', 'access' => ForumAccess::Moderators]);

    $this->actingAs(User::factory()->create())->get('/forum/intern/neues-thema')->assertNotFound();
});

it('saves a reply without script and event handlers, subscribes and redirects to the permalink', function () {
    Event::fake([ForumPostCreated::class]);
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);
    $member = User::factory()->create();

    $component = Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Hallo</p><script>alert("x")</script><p onclick="x">a</p>')
        ->call('reply')
        ->assertHasNoErrors();

    $post = ForumPost::query()->latest('id')->first();
    $component->assertRedirect($post->url());

    expect($post->author_id)->toBe($member->id)
        ->and($post->body)->not->toContain('script')
        ->and($post->body)->not->toContain('onclick')
        ->and($post->body)->toContain('<p>a</p>')
        ->and($thread->refresh()->posts_count)->toBe(2)
        ->and($thread->last_post_id)->toBe($post->id)
        ->and($forum->refresh()->posts_count)->toBe(2)
        ->and(ForumSubscription::query()->where('user_id', $member->id)->where('thread_id', $thread->id)->count())->toBe(1);

    Event::assertDispatched(ForumPostCreated::class, fn (ForumPostCreated $event) => $event->post->is($post));
});

it('keeps an existing subscription as it is', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);
    $member = User::factory()->create(['forum_notifications' => true]);
    ForumSubscription::factory()->create(['user_id' => $member->id, 'thread_id' => $thread->id, 'notify_by_email' => false]);

    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Noch einmal</p>')
        ->call('reply')
        ->assertHasNoErrors();

    expect(ForumSubscription::query()->sole()->notify_by_email)->toBeFalse();
});

it('lets only moderators reply to a closed thread', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()], ['is_closed' => true]);

    Livewire::actingAs(User::factory()->create())->test(ReplyForm::class, ['thread' => $thread])
        ->assertForbidden();

    Livewire::actingAs(forumWriteTestModerator($forum))->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Moderiert</p>')
        ->call('reply')
        ->assertHasNoErrors();

    expect($thread->refresh()->posts_count)->toBe(2);
});

it('asks to wait before a second reply within 20 seconds, but not moderators', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);
    $member = User::factory()->create();

    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Erste</p>')->call('reply')->assertHasNoErrors();
    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Zweite</p>')->call('reply')
        ->assertHasErrors(['data.body'])
        ->assertSee('Bitte warte kurz');

    expect($thread->refresh()->posts_count)->toBe(2);

    $this->travel(21)->seconds();
    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Dritte</p>')->call('reply')->assertHasNoErrors();

    $moderator = forumWriteTestModerator($forum);
    foreach (['<p>Mod 1</p>', '<p>Mod 2</p>'] as $body) {
        Livewire::actingAs($moderator)->test(ReplyForm::class, ['thread' => $thread])
            ->set('data.body', $body)->call('reply')->assertHasNoErrors();
    }

    expect($thread->refresh()->posts_count)->toBe(5);
});

it('allows five new threads per hour', function () {
    $forum = forumWriteTestForum();
    $member = User::factory()->create();

    foreach (range(1, 5) as $i) {
        Livewire::actingAs($member)->test(NewThread::class, ['forum' => $forum])
            ->set('title', "Thema {$i}")->set('data.body', '<p>Text</p>')->call('create')->assertHasNoErrors();
    }

    Livewire::actingAs($member)->test(NewThread::class, ['forum' => $forum])
        ->set('title', 'Thema 6')->set('data.body', '<p>Text</p>')->call('create')
        ->assertHasErrors(['data.body'])
        ->assertSee('Bitte warte kurz');

    expect(ForumThread::query()->count())->toBe(5);
});

it('fills the reply form with a quote of a visible post', function () {
    $forum = forumWriteTestForum();
    $author = User::factory()->create(['name' => 'Testkapitaen']);
    $thread = forumWriteTestThread($forum, [$author]);
    $post = $thread->posts()->sole();

    $component = Livewire::actingAs(User::factory()->create())
        ->test(ReplyForm::class, ['thread' => $thread, 'quote' => $post->id]);

    expect($component->instance()->form->getState()['body'])
        ->toBe('<blockquote><p><strong>Testkapitaen schrieb:</strong></p><p>Beitrag 1</p></blockquote><p></p>');
});

it('refuses to quote a hidden post', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create(), User::factory()->create()]);
    $hidden = $thread->posts()->latest('id')->first();
    $hidden->update(['is_hidden' => true]);

    Livewire::actingAs(User::factory()->create())->test(ReplyForm::class, ['thread' => $thread])
        ->call('quote', $hidden->id)
        ->assertForbidden();

    // A link with ?zitat= to a hidden post leaves the form empty instead of failing the thread page.
    $this->actingAs(User::factory()->create())
        ->get($thread->url().'?zitat='.$hidden->id)
        ->assertOk()
        ->assertSee('data-test="reply-form"', false)
        ->assertDontSee('schrieb:');
});

it('lets the author edit the own post and sets edited_at', function () {
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [$author]);
    $post = $thread->posts()->sole();

    Livewire::actingAs($author)->test(EditPost::class, ['post' => $post])
        ->assertSet('data.body', fn ($state) => filled($state))
        ->set('data.body', '<p>Korrigiert</p>')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect($post->url());

    $post->refresh();
    expect($post->body)->toBe('<p>Korrigiert</p>')
        ->and($post->edited_at)->not->toBeNull()
        ->and($post->edited_by_id)->toBe($author->id)
        ->and($post->locally_modified_at)->not->toBeNull();
});

it('refuses to edit a foreign post', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);
    $post = $thread->posts()->sole();
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('forum.posts.edit', $post))->assertForbidden();
    Livewire::actingAs($other)->test(EditPost::class, ['post' => $post])->assertForbidden();
});

it('soft-deletes the own last post and fires ForumPostDeleted', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [User::factory()->create(), $author]);
    $post = $thread->posts()->latest('id')->first();

    $this->actingAs($author)
        ->delete(route('forum.posts.destroy', $post))
        ->assertRedirect($thread->url());

    expect(ForumPost::withTrashed()->find($post->id)->trashed())->toBeTrue()
        ->and($thread->refresh()->posts_count)->toBe(1)
        ->and($forum->refresh()->posts_count)->toBe(1);

    Event::assertDispatched(ForumPostDeleted::class, fn (ForumPostDeleted $event) => $event->post->is($post) && $event->by?->is($author));
});

it('does not delete the own post once someone replied', function () {
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [$author, User::factory()->create()]);
    $first = $thread->posts()->oldest('id')->first();

    $this->actingAs($author)->delete(route('forum.posts.destroy', $first))->assertForbidden();

    expect($first->refresh()->trashed())->toBeFalse()
        ->and($author->can('delete', $first))->toBeFalse();
});

it('deletes a thread together with its only post', function () {
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [$author]);
    $post = $thread->posts()->sole();

    $this->actingAs($author)->delete(route('forum.posts.destroy', $post))->assertRedirect(route('forum.show', $forum));

    expect($thread->refresh()->trashed())->toBeTrue()
        ->and($forum->refresh()->threads_count)->toBe(0);
});

it('rejects an empty post', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);

    Livewire::actingAs(User::factory()->create())->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p></p>')
        ->call('reply')
        ->assertHasErrors(['data.body'])
        ->assertSee('Bitte schreib einen Beitrag.');

    expect($thread->refresh()->posts_count)->toBe(1);
});

it('rejects a post longer than 50000 characters after filtering', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);

    Livewire::actingAs(User::factory()->create())->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>'.str_repeat('a', 50_001).'</p>')
        ->call('reply')
        ->assertHasErrors(['data.body']);

    expect($thread->refresh()->posts_count)->toBe(1);
});

it('keeps smiley codes as text and stores emojis as they are', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create()]);
    $member = User::factory()->create();

    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread])
        ->set('data.body', '<p>Hallo 🖖 :lol</p>')
        ->call('reply')
        ->assertHasNoErrors();

    $post = ForumPost::query()->latest('id')->first();
    expect($post->body)->toBe('<p>Hallo 🖖 :lol</p>')
        ->and($post->body)->not->toContain('<img');

    $this->get($thread->refresh()->url())->assertOk()->assertSee('Hallo 🖖 :lol');
});

it('shows reply form, quote, edit and delete buttons only where allowed', function () {
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [User::factory()->create(), $author]);
    [$first, $last] = $thread->posts()->oldest('id')->get()->all();

    $this->get($thread->url())->assertOk()
        ->assertDontSee('data-test="reply-form"', false)
        ->assertDontSee('data-test="post-quote"', false)
        ->assertSee('Melde dich an');

    $this->actingAs($author)->get($thread->url())->assertOk()
        ->assertSee('data-test="reply-form"', false)
        ->assertSee('?zitat='.$first->id, false)
        ->assertSee(route('forum.posts.edit', $last, false), false)
        ->assertDontSee(route('forum.posts.edit', $first, false), false)
        ->assertSee(route('forum.posts.destroy', $last, false), false);

    $thread->update(['is_closed' => true]);
    $this->actingAs(User::factory()->create())->get($thread->url())->assertOk()
        ->assertDontSee('data-test="reply-form"', false)
        ->assertSee('Dieses Thema ist geschlossen');
});

it('offers a new thread button on the forum page to members', function () {
    forumWriteTestForum(['slug' => 'allgemeines']);

    $this->get('/forum/allgemeines')->assertOk()->assertDontSee('/forum/allgemeines/neues-thema', false);
    $this->actingAs(User::factory()->create())->get('/forum/allgemeines')->assertOk()
        ->assertSee('/forum/allgemeines/neues-thema', false);
});

/** Legacy-style body: quotes nested seven levels deep, a list and a spoiler in the innermost one. */
function forumWriteTestDeepBody(): string
{
    $inner = '<p>Ganz innen</p><ul><li><p>Punkt eins</p></li><li><p>Punkt zwei</p></li></ul>'
        .'<details><summary>Spoiler</summary><p>Geheim tief</p></details>';

    for ($level = 7; $level >= 1; $level--) {
        $inner = '<blockquote><p>Ebene '.$level.'</p>'.$inner.'</blockquote>';
    }

    return $inner.'<p>Antwort darunter</p>';
}

/**
 * Dot path (below data.body) of the deepest text node in a TipTap document, like the
 * browser sends it when the member types there.
 *
 * @param  array<string, mixed>  $node
 */
function forumWriteTestDeepestTextPath(array $node, string $path = ''): string
{
    $best = isset($node['text']) ? $path.'text' : '';

    foreach ($node['content'] ?? [] as $i => $child) {
        $candidate = forumWriteTestDeepestTextPath($child, $path.'content.'.$i.'.');

        if (substr_count($candidate, '.') > substr_count($best, '.')) {
            $best = $candidate;
        }
    }

    return $best;
}

it('quotes a legacy post with quotes nested seven deep and replies', function () {
    $forum = forumWriteTestForum();
    $thread = forumWriteTestThread($forum, [User::factory()->create(['name' => 'Testkapitaen'])]);
    $legacy = $thread->posts()->sole();
    $legacy->forceFill(['body' => forumWriteTestDeepBody(), 'is_legacy' => true])->save();

    $component = Livewire::actingAs(User::factory()->create())
        ->test(ReplyForm::class, ['thread' => $thread, 'quote' => $legacy->id]);

    // Typing in the innermost list item updates a deep path of the editor document.
    $path = forumWriteTestDeepestTextPath($component->get('data.body'));
    expect(substr_count($path, '.'))->toBeGreaterThan(20);

    $component->set('data.body.'.$path, 'Punkt zwei, ergänzt')
        ->call('reply')
        ->assertHasNoErrors();

    $reply = ForumPost::query()->latest('id')->first();
    expect($reply->id)->not->toBe($legacy->id)
        ->and(substr_count($reply->body, '<blockquote>'))->toBe(8)
        ->and($reply->body)->toContain('<strong>Testkapitaen schrieb:</strong>')
        ->toContain('Punkt zwei, ergänzt')
        ->toContain('<details>')
        ->toContain('<summary>Spoiler</summary>')
        ->toContain('<ul>');
});

it('edits a legacy post with quotes nested seven deep', function () {
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [$author]);
    $legacy = $thread->posts()->sole();
    $legacy->forceFill(['body' => forumWriteTestDeepBody(), 'is_legacy' => true])->save();

    $component = Livewire::actingAs($author)->test(EditPost::class, ['post' => $legacy]);
    $path = forumWriteTestDeepestTextPath($component->get('data.body'));

    $component->set('data.body.'.$path, 'Geändert ganz innen')
        ->call('save')
        ->assertHasNoErrors();

    $legacy->refresh();
    expect(substr_count($legacy->body, '<blockquote>'))->toBe(7)
        ->and($legacy->body)->toContain('Geändert ganz innen')
        ->toContain('<details>')
        ->toContain('<p>Antwort darunter</p>')
        ->and($legacy->edited_at)->not->toBeNull();
});

it('fires ForumPostDeleted once when the own post is deleted twice at the same time', function () {
    Event::fake([ForumPostDeleted::class]);
    $forum = forumWriteTestForum();
    $author = User::factory()->create();
    $thread = forumWriteTestThread($forum, [User::factory()->create(), $author]);
    $post = $thread->posts()->latest('id')->first();
    $racing = ForumPost::query()->find($post->id);

    app(DeleteOwnPost::class)->handle($author, $post);
    app(DeleteOwnPost::class)->handle($author, $racing);

    Event::assertDispatchedTimes(ForumPostDeleted::class, 1);
    expect($thread->refresh()->posts_count)->toBe(1)
        ->and($thread->trashed())->toBeFalse();
});

it('quotes only posts of the thread replied to, never posts of a moderators forum', function () {
    $public = forumWriteTestForum();
    $restricted = forumWriteTestForum(['access' => ForumAccess::Moderators]);
    $moderator = User::factory()->create();
    $restricted->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = forumWriteTestThread($public, [User::factory()->create()]);
    $secret = forumWriteTestThread($restricted, [User::factory()->create()])->posts()->sole();
    $secret->update(['body' => '<p>Interne Absprache</p>']);

    $component = Livewire::actingAs($moderator)->test(ReplyForm::class, ['thread' => $thread, 'quote' => $secret->id]);
    expect($component->instance()->form->getState()['body'] ?? '')->not->toContain('Interne Absprache');

    Livewire::actingAs($moderator)->test(ReplyForm::class, ['thread' => $thread])
        ->call('quote', $secret->id)
        ->assertNotFound();
});
