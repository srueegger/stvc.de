<?php

use App\Forum\Actions\CreateReply;
use App\Forum\Events\ForumPostCreated;
use App\Forum\ForumAccess;
use App\Forum\ForumCounters;
use App\Livewire\Account\AccountSettings;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use App\Notifications\ForumReplyNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function forumSubscriptionTestForum(array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create($attributes);
}

/** A thread with one post an hour ago and up-to-date counters. */
function forumSubscriptionTestThread(?Forum $forum = null, string $title = 'Ein Thema'): ForumThread
{
    $forum ??= forumSubscriptionTestForum();
    $author = User::factory()->create(['created_at' => now()->subYear()]);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['author_id' => $author->id, 'title' => $title]);
    ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $author->id, 'created_at' => now()->subHour()]);

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return $thread->refresh();
}

/** A member registered a year ago, subscribed to $thread with mail. */
function forumSubscriptionTestSubscriber(ForumThread $thread, array $attributes = []): User
{
    $member = User::factory()->create(['created_at' => now()->subYear(), ...$attributes]);
    ForumSubscription::factory()->create(['user_id' => $member->id, 'thread_id' => $thread->id, 'notify_by_email' => true]);

    return $member;
}

/** A reply by a new member, a minute later than everything before. */
function forumSubscriptionTestReply(ForumThread $thread, string $body = '<p>Eine Antwort</p>', ?User $author = null): ForumPost
{
    test()->travel(1)->minutes();

    return app(CreateReply::class)->handle($author ?? User::factory()->create(), $thread->fresh(), $body);
}

it('mails a subscriber once per visit, however many replies follow', function () {
    $thread = forumSubscriptionTestThread(title: 'Die beste Folge');
    $member = forumSubscriptionTestSubscriber($thread);

    $first = forumSubscriptionTestReply($thread);
    forumSubscriptionTestReply($thread);

    Notification::assertSentToTimes($member, ForumReplyNotification::class, 1);
    Notification::assertSentTo($member, ForumReplyNotification::class, fn (ForumReplyNotification $n) => $n->post->is($first));

    $this->actingAs($member)->get($thread->url())->assertOk();
    $third = forumSubscriptionTestReply($thread);

    Notification::assertSentToTimes($member, ForumReplyNotification::class, 2);
    Notification::assertSentTo($member, ForumReplyNotification::class, fn (ForumReplyNotification $n) => $n->post->is($third));
});

it('claims the notification atomically', function () {
    $thread = forumSubscriptionTestThread();
    $member = forumSubscriptionTestSubscriber($thread);
    $subscription = ForumSubscription::query()->where('user_id', $member->id)->sole();

    // Another request claimed it between the read and the update of this one.
    ForumSubscription::query()->whereKey($subscription->id)->update(['notified_at' => now()]);
    forumSubscriptionTestReply($thread);

    Notification::assertNothingSentTo($member);
});

it('does not mail the author, members without mails, unverified accounts or members who lost access', function () {
    $forum = forumSubscriptionTestForum();
    $thread = forumSubscriptionTestThread($forum);
    $author = forumSubscriptionTestSubscriber($thread);
    $muted = forumSubscriptionTestSubscriber($thread, ['forum_notifications' => false]);
    $unverified = forumSubscriptionTestSubscriber($thread, ['email_verified_at' => null]);
    $quiet = User::factory()->create(['created_at' => now()->subYear()]);
    ForumSubscription::factory()->create(['user_id' => $quiet->id, 'thread_id' => $thread->id, 'notify_by_email' => false]);
    $reader = forumSubscriptionTestSubscriber($thread);

    forumSubscriptionTestReply($thread, author: $author);

    Notification::assertSentToTimes($reader, ForumReplyNotification::class, 1);
    Notification::assertNothingSentTo($author);
    Notification::assertNothingSentTo($muted);
    Notification::assertNothingSentTo($unverified);
    Notification::assertNothingSentTo($quiet);

    // The forum becomes moderators only: the reader may no longer see it.
    $this->actingAs($reader)->get($thread->url())->assertOk();
    $forum->update(['access' => ForumAccess::Moderators]);
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);
    forumSubscriptionTestReply($thread, author: $moderator);

    Notification::assertSentToTimes($reader, ForumReplyNotification::class, 1);
});

it('does not mail for a hidden post', function () {
    $thread = forumSubscriptionTestThread();
    $member = forumSubscriptionTestSubscriber($thread);
    $this->travel(1)->minutes();
    $post = ForumPost::factory()->for($thread, 'thread')->createQuietly(['is_hidden' => true]);

    event(new ForumPostCreated($post));

    Notification::assertNothingSentTo($member);
    expect(ForumSubscription::query()->where('user_id', $member->id)->value('notified_at'))->toBeNull();
});

/** The notification the fake recorded for $member (the only one). */
function forumSubscriptionTestSent(User $member): ForumReplyNotification
{
    $notification = null;
    Notification::assertSentTo($member, ForumReplyNotification::class, function (ForumReplyNotification $n) use (&$notification) {
        $notification = $n;

        return true;
    });

    return $notification;
}

/**
 * Delivers $notification as the queue would (serialized, models restored from the database)
 * through the real mail channel; returns the number of mails sent.
 */
function forumSubscriptionTestDeliver(User $member, ForumReplyNotification $notification): int
{
    $sent = 0;
    Event::listen(NotificationSent::class, function () use (&$sent) {
        $sent++;
    });

    try {
        $restored = unserialize(serialize($notification));
    } catch (ModelNotFoundException) {
        // The queue drops the job (deleteWhenMissingModels): no mail.
        expect($notification->deleteWhenMissingModels)->toBeTrue();

        return 0;
    }

    (new ChannelManager(app()))->sendNow($member->fresh(), $restored);

    return $sent;
}

const FORUM_SUBSCRIPTION_TEST_SPECIAL = 'Test-Nick 1.5 [x](https://example.org) *a* _b_ #c <d> & e';

it('writes the mail with title, author, a plain-text excerpt and both links, literally in both parts', function () {
    $thread = forumSubscriptionTestThread(title: 'Titel '.FORUM_SUBSCRIPTION_TEST_SPECIAL);
    $member = forumSubscriptionTestSubscriber($thread);
    $author = User::factory()->create(['name' => 'Test-Nick.P_1']);
    // In the post a "<d>" would be markup (dropped from the excerpt); "3 < 4 > 2" stays text.
    $special = 'Test-Nick 1.5 [x](https://example.org) *a* _b_ #c 3 < 4 > 2 & e';
    $body = '<p>Mail an a+b=c@example.org: '.e($special).' <strong>fett</strong> '.str_repeat('Warpkern ', 60).'</p>';

    $post = forumSubscriptionTestReply($thread, $body, $author);
    $notification = forumSubscriptionTestSent($member);

    expect($notification)->toBeInstanceOf(ShouldQueue::class);

    $mail = $notification->toMail($member);
    $html = (string) $mail->render();
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());
    $literalHtml = 'Test-Nick 1.5 [x](https://example.org) *a* _b_ #c &lt;d&gt; &amp; e';

    expect($mail->subject)->toBe('Neue Antwort in: Titel '.FORUM_SUBSCRIPTION_TEST_SPECIAL)
        // HTML part: everything literal, no link, emphasis or markup from member text.
        ->and($html)->toContain('Test-Nick.P_1')
        ->and($html)->toContain('Titel '.$literalHtml)
        ->and($html)->toContain('Mail an a+b=c@example.org: Test-Nick 1.5 [x](https://example.org) *a* _b_ #c 3 &lt; 4 &gt; 2 &amp; e fett Warpkern')
        ->and($html)->not->toContain('href="https://example.org"')
        ->and($html)->not->toContain('<em>')
        ->and($html)->not->toContain('<strong>fett')
        ->and($html)->not->toContain('&#')
        ->and($html)->toContain(e(url($post->url())))
        ->and($html)->toContain('/forum/abo/')
        // Text part: clean characters, no backslashes or entities.
        ->and($text)->toContain('Test-Nick.P_1')
        ->and($text)->toContain('Titel '.FORUM_SUBSCRIPTION_TEST_SPECIAL)
        ->and($text)->toContain('Mail an a+b=c@example.org: '.$special.' fett Warpkern')
        ->and($text)->not->toContain('\\')
        ->and($text)->not->toContain('&#')
        ->and($text)->toContain(url($post->url()))
        ->and($text)->toContain('/forum/abo/');

    $excerpt = $notification->excerpt();
    expect(mb_strlen($excerpt))->toBeLessThanOrEqual(300)
        ->and($excerpt)->toStartWith('Mail an a+b=c@example.org: '.$special.' fett Warpkern');

    // Sent through the real mail channel as well.
    expect(forumSubscriptionTestDeliver($member, $notification))->toBe(1);
});

it('checks again when the queue sends the mail', function (Closure $change) {
    $forum = forumSubscriptionTestForum();
    $thread = forumSubscriptionTestThread($forum);
    $member = forumSubscriptionTestSubscriber($thread);
    $post = forumSubscriptionTestReply($thread);
    $notification = forumSubscriptionTestSent($member);

    $change($post, $forum, $member);

    expect(forumSubscriptionTestDeliver($member, $notification))->toBe(0);
})->with([
    // Typed Closure parameter: Pest passes the closures as they are.
    'post hidden' => fn (ForumPost $post) => $post->update(['is_hidden' => true]),
    'post deleted' => fn (ForumPost $post) => $post->delete(),
    'thread deleted' => fn (ForumPost $post) => $post->thread->delete(),
    'forum restricted' => fn (ForumPost $post, Forum $forum) => $forum->update(['access' => ForumAccess::Moderators]),
    'mails of the subscription off' => fn (ForumPost $post, Forum $forum, User $member) => ForumSubscription::query()->where('user_id', $member->id)->update(['notify_by_email' => false]),
    'subscription ended' => fn (ForumPost $post, Forum $forum, User $member) => ForumSubscription::query()->where('user_id', $member->id)->delete(),
    'account setting off' => fn (ForumPost $post, Forum $forum, User $member) => $member->forceFill(['forum_notifications' => false])->save(),
    'email unverified' => fn (ForumPost $post, Forum $forum, User $member) => $member->forceFill(['email_verified_at' => null])->save(),
    'account anonymized' => fn (ForumPost $post, Forum $forum, User $member) => $member->forceFill(['anonymized_at' => now()])->save(),
]);

it('turns the mails of a subscription off with the signed link, without login', function () {
    $thread = forumSubscriptionTestThread(title: 'Abbestellen');
    $member = forumSubscriptionTestSubscriber($thread);
    $subscription = ForumSubscription::query()->where('user_id', $member->id)->sole();
    $url = ForumReplyNotification::unsubscribeUrl($subscription);

    $this->get($url.'x')->assertForbidden();
    $this->get(str_replace('/abo/'.$subscription->id.'/', '/abo/'.($subscription->id + 1).'/', $url))->assertForbidden();
    expect($subscription->fresh()->notify_by_email)->toBeTrue();

    $this->get($url)->assertOk()->assertSee('keine E-Mails mehr');

    expect($subscription->fresh()->notify_by_email)->toBeFalse()
        ->and(ForumSubscription::query()->whereKey($subscription->id)->exists())->toBeTrue();

    forumSubscriptionTestReply($thread);
    Notification::assertNothingSentTo($member);
});

it('subscribes and unsubscribes from the thread page', function () {
    $thread = forumSubscriptionTestThread();
    $member = User::factory()->create(['forum_notifications' => false]);
    $this->actingAs($member);

    $this->get($thread->url())->assertSee('data-test="thread-subscribe"', false);

    $this->post(route('forum.subscribe', $thread))->assertRedirect($thread->url());
    $subscription = ForumSubscription::query()->where('user_id', $member->id)->sole();
    expect($subscription->thread_id)->toBe($thread->id)
        ->and($subscription->notify_by_email)->toBeFalse();

    $this->get($thread->url())->assertSee('data-test="thread-unsubscribe"', false);

    $this->delete(route('forum.subscribe', $thread))->assertRedirect($thread->url());
    expect(ForumSubscription::query()->where('user_id', $member->id)->exists())->toBeFalse();

    $this->post(route('forum.subscribe', $thread))->assertRedirect();
    expect(ForumSubscription::query()->where('user_id', $member->id)->sole()->notify_by_email)->toBeFalse();
});

it('does not subscribe to threads the member cannot see, and needs a verified account', function () {
    $hidden = forumSubscriptionTestThread(forumSubscriptionTestForum(['access' => ForumAccess::Moderators]));
    $deleted = forumSubscriptionTestThread();
    $deleted->delete();

    $this->actingAs(User::factory()->create());
    $this->post(route('forum.subscribe', $hidden))->assertNotFound();
    $this->post(route('forum.subscribe', $deleted))->assertNotFound();

    $this->actingAs(User::factory()->unverified()->create());
    $this->post(route('forum.subscribe', forumSubscriptionTestThread()))->assertRedirect();

    $this->app['auth']->forgetGuards();
    $this->post(route('forum.subscribe', forumSubscriptionTestThread()))->assertRedirect('/anmelden');

    expect(ForumSubscription::query()->count())->toBe(0);
});

it('lists the subscribed threads, unread first, and marks all as read', function () {
    $member = User::factory()->create(['created_at' => now()->subYear()]);
    $forum = forumSubscriptionTestForum();
    $read = forumSubscriptionTestThread($forum, 'Gelesenes Thema');
    $unread = forumSubscriptionTestThread($forum, 'Ungelesenes Thema');
    $other = forumSubscriptionTestThread($forum, 'Nicht abonniert');
    $secret = forumSubscriptionTestThread(forumSubscriptionTestForum(['access' => ForumAccess::Moderators]), 'Geheimes Thema');
    foreach ([$read, $unread, $secret] as $thread) {
        ForumSubscription::factory()->create(['user_id' => $member->id, 'thread_id' => $thread->id]);
    }
    $this->actingAs($member);
    $this->get($read->url())->assertOk();
    $this->get($unread->url())->assertOk();
    // The read thread has the newer post, but the member has read it.
    forumSubscriptionTestReply($unread);
    forumSubscriptionTestReply($read);
    $this->get($read->url())->assertOk();

    $this->get('/forum/abos')
        ->assertOk()
        ->assertSeeInOrder(['Ungelesenes Thema', 'neu', 'Gelesenes Thema'])
        ->assertDontSee('Nicht abonniert')
        ->assertDontSee('Geheimes Thema');

    $this->get('/forum')->assertSee('data-test="forum-unread"', false);

    $this->travel(1)->minutes();
    $this->post('/forum/gelesen')->assertRedirect(route('forum.index', [], false));

    expect($member->fresh()->forum_marked_read_at)->not->toBeNull();
    $this->get('/forum')->assertDontSee('data-test="forum-unread"', false)->assertDontSee('data-test="community-nav-count"', false);
    $this->get('/forum/abos')->assertOk()->assertDontSee('data-test="thread-unread"', false);
});

it('needs a verified member for the subscription list and marking all as read', function () {
    $this->get('/forum/abos')->assertRedirect('/anmelden');
    $this->post('/forum/gelesen')->assertRedirect('/anmelden');
});

it('shows the number of unread subscribed threads at the forum entry, per account', function () {
    $member = User::factory()->create(['created_at' => now()->subYear()]);
    $forum = forumSubscriptionTestForum();
    $threads = [forumSubscriptionTestThread($forum), forumSubscriptionTestThread($forum), forumSubscriptionTestThread($forum)];
    foreach ($threads as $thread) {
        ForumSubscription::factory()->create(['user_id' => $member->id, 'thread_id' => $thread->id]);
    }
    $this->actingAs($member)->get($threads[2]->url())->assertOk();

    $this->get('/mitglieder')
        ->assertOk()
        ->assertSeeInOrder(['>Forum', 'data-test="community-nav-count"', '2', 'abonnierte Themen mit neuen Beiträgen'], false);

    // Warm page cache, next account: no number of the previous one.
    $this->get('/forum')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->get('/forum')->assertOk()->assertDontSee('data-test="community-nav-count"', false);
    $this->actingAs(User::factory()->create(['created_at' => now()->subYear()]))
        ->get('/forum')->assertOk()->assertDontSee('data-test="community-nav-count"', false);
});

it('lets members switch the reply mails off in the account settings', function () {
    // Fresh: the column default (on) comes from the database.
    $member = User::factory()->create()->fresh();

    Livewire::actingAs($member)->test(AccountSettings::class)
        ->assertSet('forum_notifications', true)
        ->set('forum_notifications', false)
        ->assertSee('E-Mail bei neuen Antworten in abonnierten Themen');

    expect($member->fresh()->forum_notifications)->toBeFalse();

    Livewire::actingAs($member->fresh())->test(AccountSettings::class)
        ->assertSet('forum_notifications', false)
        ->set('forum_notifications', true);

    expect($member->fresh()->forum_notifications)->toBeTrue();
});
