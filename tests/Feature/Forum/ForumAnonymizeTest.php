<?php

use App\Forum\Actions\AnonymizeOwnPosts;
use App\Forum\ForumCounters;
use App\Forum\ReportStatus;
use App\Livewire\Account\AccountSettings;
use App\Livewire\Forum\ReplyForm;
use App\Members\AnonymizeMember;
use App\Members\Events\MemberAnonymized;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\ForumThreadRead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/** Verified member with password "password" (factory), a public profile and an unusual nickname. */
function forumAnonymizeTestMember(string $name = 'Quarkhandel'): User
{
    $user = User::factory()->claimed()->create(['name' => $name]);
    $user->assignRole(Role::findOrCreate('mitglied', 'web'));
    $user->profile()->create();

    return $user;
}

/**
 * A forum with a thread started by $author: its posts, then one by somebody else (the
 * last post of the thread), with up-to-date counters.
 *
 * @return array{0: Forum, 1: ForumThread}
 */
function forumAnonymizeTestThread(User $author, int $ownPosts = 2): array
{
    $forum = Forum::factory()->for(ForumCategory::factory(), 'category')->create();
    $thread = ForumThread::factory()->for($forum)->createQuietly(['author_id' => $author->id, 'title' => 'Warpkern im Test']);
    $start = now()->subHour();

    for ($i = 0; $i < $ownPosts; $i++) {
        ForumPost::factory()->for($thread, 'thread')->createQuietly([
            'author_id' => $author->id,
            'body' => '<p>Beitrag '.($i + 1).'</p>',
            'created_at' => $start->copy()->addMinutes($i),
        ]);
    }

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return [$forum, $thread->refresh()];
}

function forumAnonymizeTestSettings(User $user): Testable
{
    return Livewire::actingAs($user)->test(AccountSettings::class);
}

it('shows the nickname nowhere in the forum after anonymizing the own posts', function () {
    $member = forumAnonymizeTestMember();
    [$forum, $thread] = forumAnonymizeTestThread($member);
    $deleted = ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $member->id]);
    $deleted->delete();
    $other = ForumThread::factory()->for($forum)->createQuietly(['author_id' => User::factory()->create()->id]);
    $foreign = ForumPost::factory()->for($other, 'thread')->createQuietly(['author_id' => $other->author_id]);

    // Before: nickname and profile link are on all three pages.
    foreach (['/forum', route('forum.show', $forum, false), $thread->url()] as $path) {
        $this->get($path)->assertOk()->assertSee('Quarkhandel');
    }
    $profileUrl = (string) $member->profileUrl();
    $this->get($thread->url())->assertSee($profileUrl);

    forumAnonymizeTestSettings($member)
        ->set('anonymize_password', 'password')
        ->call('anonymizeForumPosts')
        ->assertHasNoErrors()
        ->assertSet('notice', AccountSettings::POSTS_ANONYMIZED_MESSAGE)
        ->assertSet('anonymize_password', '');

    auth()->logout();

    foreach (['/forum', route('forum.show', $forum, false), $thread->url()] as $path) {
        $this->get($path)->assertOk()
            ->assertDontSee('Quarkhandel')
            ->assertDontSee($profileUrl, false)
            ->assertSee(ForumPost::HIDDEN_AUTHOR_LABEL);
    }

    $posts = ForumPost::withTrashed()->where('author_id', $member->id)->get();
    expect($posts)->toHaveCount(3)
        // Only the author is hidden: the posts stay open to a re-conversion by the import.
        ->and($posts->every(fn (ForumPost $post) => $post->author_hidden && $post->locally_modified_at === null))->toBeTrue()
        ->and($thread->refresh()->author_hidden)->toBeTrue()
        ->and($foreign->refresh()->author_hidden)->toBeFalse()
        ->and($other->refresh()->author_hidden)->toBeFalse()
        ->and($member->refresh()->forum_posts_anonymized_at)->not->toBeNull();
});

it('logs the anonymization with ids only', function () {
    $member = forumAnonymizeTestMember();
    forumAnonymizeTestThread($member, 3);

    app(AnonymizeOwnPosts::class)->handle($member);

    $activity = Activity::query()->where('log_name', 'forum')->where('description', 'posts-anonymized')->sole();
    expect($activity->causer_id)->toBe($member->id)
        ->and($activity->subject_id)->toBe($member->id)
        ->and($activity->properties->all())->toBe(['user_id' => $member->id, 'posts' => 3, 'threads' => 1])
        ->and(json_encode($activity->getAttributes()))->not->toContain('Quarkhandel');
});

it('shows the nickname again on posts written after the anonymization', function () {
    $member = forumAnonymizeTestMember();
    [, $thread] = forumAnonymizeTestThread($member);
    app(AnonymizeOwnPosts::class)->handle($member);

    Livewire::actingAs($member)->test(ReplyForm::class, ['thread' => $thread->refresh()])
        ->set('data.body', '<p>Wieder da</p>')
        ->call('reply')
        ->assertHasNoErrors();

    $reply = ForumPost::query()->latest('id')->first();
    expect($reply->author_hidden)->toBeFalse();

    auth()->logout();
    $this->get($thread->url())->assertOk()->assertSeeInOrder([ForumPost::HIDDEN_AUTHOR_LABEL, 'Quarkhandel', 'Wieder da']);
});

it('changes nothing with a wrong or missing password', function (string $password, string $message) {
    $member = forumAnonymizeTestMember();
    [, $thread] = forumAnonymizeTestThread($member);

    forumAnonymizeTestSettings($member)
        ->set('anonymize_password', $password)
        ->call('anonymizeForumPosts')
        ->assertHasErrors(['anonymize_password' => $message])
        ->assertSet('notice', null);

    expect(ForumPost::query()->where('author_hidden', true)->exists())->toBeFalse()
        ->and(ForumPost::query()->whereNotNull('locally_modified_at')->exists())->toBeFalse()
        ->and($thread->refresh()->author_hidden)->toBeFalse()
        ->and($member->refresh()->forum_posts_anonymized_at)->toBeNull()
        ->and(Activity::query()->where('description', 'posts-anonymized')->exists())->toBeFalse();
})->with([
    'wrong' => ['falsch', AccountSettings::WRONG_PASSWORD],
    'missing' => ['', 'Bitte gib dein Passwort ein.'],
]);

it('offers the anonymization only to verified members', function () {
    $member = forumAnonymizeTestMember();

    forumAnonymizeTestSettings($member)
        ->assertSee('Meine Forenbeiträge anonymisieren')
        ->assertSee('Der Schritt lässt sich nicht rückgängig machen.')
        ->assertSee('Zitate in Beiträgen anderer Mitglieder bleiben unverändert.');

    $unverified = User::factory()->unverified()->create();
    forumAnonymizeTestThread($unverified);

    forumAnonymizeTestSettings($unverified)
        ->assertDontSee('Meine Forenbeiträge anonymisieren')
        ->set('anonymize_password', 'password')
        ->call('anonymizeForumPosts')
        ->assertForbidden();

    expect(ForumPost::query()->where('author_hidden', true)->exists())->toBeFalse();
});

it('cleans up the forum data of a deleted account and keeps its posts as former member', function () {
    $member = forumAnonymizeTestMember();
    [$forum, $thread] = forumAnonymizeTestThread($member);
    $otherThread = ForumThread::factory()->for($forum)->createQuietly();
    $otherPost = ForumPost::factory()->for($otherThread, 'thread')->createQuietly();
    ForumSubscription::factory()->for($member)->create(['thread_id' => $thread->id]);
    ForumSubscription::factory()->for($member)->create(['thread_id' => $otherThread->id]);
    ForumThreadRead::factory()->for($member)->create(['thread_id' => $thread->id]);
    $open = ForumReport::factory()->create(['post_id' => $otherPost->id, 'reporter_id' => $member->id]);
    $handledPost = ForumPost::factory()->for($otherThread, 'thread')->createQuietly();
    $handled = ForumReport::factory()->create(['post_id' => $handledPost->id, 'reporter_id' => $member->id, 'status' => ReportStatus::Resolved]);
    $forum->moderators()->attach($member, ['confirmed_at' => now()]);

    // Data of other members stays.
    $someone = User::factory()->create();
    ForumSubscription::factory()->for($someone)->create(['thread_id' => $thread->id]);
    ForumThreadRead::factory()->for($someone)->create(['thread_id' => $thread->id]);
    $foreignReport = ForumReport::factory()->create(['post_id' => $otherPost->id, 'reporter_id' => $someone->id]);
    $forum->moderators()->attach($someone, ['confirmed_at' => now()]);

    app(AnonymizeMember::class)->handle($member);

    expect(ForumSubscription::query()->where('user_id', $member->id)->exists())->toBeFalse()
        ->and(ForumThreadRead::query()->where('user_id', $member->id)->exists())->toBeFalse()
        ->and(ForumReport::query()->find($open->id))->toBeNull()
        ->and(ForumReport::query()->find($handled->id))->not->toBeNull()
        ->and(DB::table('forum_moderator')->where('user_id', $member->id)->exists())->toBeFalse()
        ->and(ForumSubscription::query()->where('user_id', $someone->id)->count())->toBe(1)
        ->and(ForumThreadRead::query()->where('user_id', $someone->id)->count())->toBe(1)
        ->and(ForumReport::query()->find($foreignReport->id))->not->toBeNull()
        ->and(DB::table('forum_moderator')->where('user_id', $someone->id)->count())->toBe(1)
        ->and(ForumPost::query()->where('author_id', $member->id)->count())->toBe(2);

    $this->get($thread->url())->assertOk()
        ->assertSee(User::ANONYMIZED_NAME)
        ->assertDontSee('Quarkhandel');
});

it('rolls the cleanup back with the anonymization when a later listener fails', function () {
    $member = forumAnonymizeTestMember();
    [$forum, $thread] = forumAnonymizeTestThread($member);
    ForumSubscription::factory()->for($member)->create(['thread_id' => $thread->id]);
    ForumThreadRead::factory()->for($member)->create(['thread_id' => $thread->id]);
    $forum->moderators()->attach($member, ['confirmed_at' => now()]);

    Event::listen(MemberAnonymized::class, fn () => throw new RuntimeException('Listener fehlgeschlagen'));

    expect(fn () => app(AnonymizeMember::class)->handle($member))->toThrow(RuntimeException::class);

    expect(User::query()->find($member->id)->anonymized_at)->toBeNull()
        ->and(ForumSubscription::query()->where('user_id', $member->id)->count())->toBe(1)
        ->and(ForumThreadRead::query()->where('user_id', $member->id)->count())->toBe(1)
        ->and(DB::table('forum_moderator')->where('user_id', $member->id)->count())->toBe(1);
});
