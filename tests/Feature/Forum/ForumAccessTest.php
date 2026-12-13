<?php

use App\Forum\ForumAccess;
use App\Models\Forum;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Three forums A (moderators), B (moderators) and C (admins) plus an open one.
 *
 * @return array{open: Forum, a: Forum, b: Forum, admins: Forum}
 */
function forumTestForums(): array
{
    return [
        'open' => Forum::factory()->create(['access' => ForumAccess::All]),
        'a' => Forum::factory()->create(['access' => ForumAccess::Moderators]),
        'b' => Forum::factory()->create(['access' => ForumAccess::Moderators]),
        'admins' => Forum::factory()->create(['access' => ForumAccess::Admins]),
    ];
}

/**
 * Ids of the forums the viewer sees, via scope and via isVisibleTo (must agree).
 *
 * @param  array<string, Forum>  $forums
 * @return list<string>
 */
function forumTestVisibleKeys(array $forums, ?User $viewer): array
{
    $scoped = Forum::query()->visibleTo($viewer)->pluck('id')->all();
    $keys = [];

    foreach ($forums as $key => $forum) {
        expect(in_array($forum->id, $scoped, true))->toBe($forum->isVisibleTo($viewer), "Scope und isVisibleTo weichen ab: {$key}");

        if ($forum->isVisibleTo($viewer)) {
            $keys[] = $key;
        }
    }

    return $keys;
}

it('shows guests and unconfirmed accounts only open forums', function () {
    $forums = forumTestForums();

    expect(forumTestVisibleKeys($forums, null))->toBe(['open'])
        ->and(forumTestVisibleKeys($forums, User::factory()->unverified()->create()))->toBe(['open'])
        ->and(forumTestVisibleKeys($forums, User::factory()->create()))->toBe(['open']);
});

it('shows a forum moderator only the own moderators forum', function () {
    $forums = forumTestForums();
    $moderator = User::factory()->create();
    $forums['a']->moderators()->attach($moderator, ['confirmed_at' => now()]);

    expect(forumTestVisibleKeys($forums, $moderator))->toBe(['open', 'a'])
        ->and($forums['a']->isModeratedBy($moderator))->toBeTrue()
        ->and($forums['b']->isModeratedBy($moderator))->toBeFalse()
        ->and($moderator->can('moderate', $forums['a']))->toBeTrue()
        ->and($moderator->can('view', $forums['b']))->toBeFalse();
});

it('shows a global moderator all moderators forums but no admin forum', function () {
    $forums = forumTestForums();
    $moderator = User::factory()->withRole('moderator')->create();

    expect(forumTestVisibleKeys($forums, $moderator))->toBe(['open', 'a', 'b'])
        ->and($forums['open']->isModeratedBy($moderator))->toBeTrue();
});

it('shows an admin everything', function () {
    $forums = forumTestForums();

    expect(forumTestVisibleKeys($forums, User::factory()->withRole('admin')->create()))->toBe(['open', 'a', 'b', 'admins']);
});

it('grants roles and moderator assignments nothing without a confirmed address', function () {
    $forums = forumTestForums();
    $admin = User::factory()->unverified()->withRole('admin')->create();
    $moderator = User::factory()->unverified()->create();
    $moderator->assignRole(Role::findOrCreate('moderator', 'web'));
    $forums['a']->moderators()->attach($moderator, ['confirmed_at' => now()]);

    expect(forumTestVisibleKeys($forums, $admin))->toBe(['open'])
        ->and(forumTestVisibleKeys($forums, $moderator))->toBe(['open'])
        ->and($forums['a']->isModeratedBy($moderator))->toBeFalse();
});

it('hides hidden posts from everyone but the moderators of the forum', function () {
    $forums = forumTestForums();
    $moderator = User::factory()->create();
    $forums['open']->moderators()->attach($moderator, ['confirmed_at' => now()]);
    $thread = ForumThread::factory()->for($forums['open'])->create();
    $visible = ForumPost::factory()->for($thread, 'thread')->create();
    $hidden = ForumPost::factory()->for($thread, 'thread')->hidden()->create();
    $restricted = ForumPost::factory()->for(ForumThread::factory()->for($forums['a']), 'thread')->create();

    $ids = fn (?User $viewer) => ForumPost::query()->visibleTo($viewer)->orderBy('id')->pluck('id')->all();

    expect($ids(null))->toBe([$visible->id])
        ->and($ids(User::factory()->create()))->toBe([$visible->id])
        ->and($ids($moderator))->toBe([$visible->id, $hidden->id])
        ->and($ids(User::factory()->withRole('admin')->create()))->toBe([$visible->id, $hidden->id, $restricted->id])
        ->and($moderator->can('view', $hidden))->toBeTrue()
        ->and(User::factory()->create()->can('view', $hidden))->toBeFalse()
        ->and(User::factory()->create()->can('view', $restricted))->toBeFalse()
        ->and(User::factory()->create()->can('view', $visible))->toBeTrue();
});

it('hides posts and threads of deleted threads', function () {
    $thread = ForumThread::factory()->create();
    $post = ForumPost::factory()->for($thread, 'thread')->create();
    $thread->delete();

    $member = User::factory()->create();

    expect(ForumPost::query()->visibleTo($member)->count())->toBe(0)
        ->and($member->can('view', $thread))->toBeFalse()
        ->and($member->can('view', $post->refresh()))->toBeFalse();
});

it('grants a moderator assignment from the legacy import nothing until an admin confirmed it', function () {
    $forums = forumTestForums();
    $moderator = User::factory()->claimed()->create();
    $forums['a']->moderators()->attach($moderator);
    $forums['open']->moderators()->attach($moderator);
    $hidden = ForumPost::factory()->for(ForumThread::factory()->for($forums['open']), 'thread')->hidden()->create();

    expect($moderator->isVerifiedMember())->toBeTrue()
        ->and(forumTestVisibleKeys($forums, $moderator))->toBe(['open'])
        ->and($forums['open']->isModeratedBy($moderator))->toBeFalse()
        ->and($moderator->can('moderate', $forums['open']))->toBeFalse()
        ->and(Forum::query()->moderatedBy($moderator)->count())->toBe(0)
        ->and(ForumPost::query()->visibleTo($moderator)->whereKey($hidden->id)->exists())->toBeFalse();

    DB::table('forum_moderator')->where('user_id', $moderator->id)->update(['confirmed_at' => now()]);

    expect(forumTestVisibleKeys($forums, $moderator))->toBe(['open', 'a'])
        ->and($forums['open']->isModeratedBy($moderator))->toBeTrue()
        ->and(Forum::query()->moderatedBy($moderator)->pluck('id')->sort()->values()->all())->toBe([$forums['open']->id, $forums['a']->id])
        ->and(ForumPost::query()->visibleTo($moderator)->whereKey($hidden->id)->exists())->toBeTrue();
});
