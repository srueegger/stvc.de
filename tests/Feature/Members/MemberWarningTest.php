<?php

use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\RelationManagers\WarningsRelationManager;
use App\Forum\ForumCounters;
use App\Forum\Moderation\WarnMember;
use App\Livewire\Forum\ThreadModeration;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\MemberWarning;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * A post by $author in a forum moderated by the returned moderator.
 *
 * @return array{post: ForumPost, moderator: User}
 */
function memberWarningTestPost(?User $author): array
{
    $forum = Forum::factory()->for(ForumCategory::factory(), 'category')->create();
    $forum->moderators()->attach($moderator = User::factory()->create(), ['confirmed_at' => now()]);

    $thread = ForumThread::factory()->for($forum)->createQuietly(['author_id' => $author?->id]);
    $post = ForumPost::factory()->for($thread, 'thread')->createQuietly($author === null
        ? ['author_id' => null, 'author_name' => 'Gast']
        : ['author_id' => $author->id]);

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return ['post' => $post->refresh(), 'moderator' => $moderator];
}

it('warns the author of a post with level and reason and logs it', function () {
    $author = User::factory()->create();
    ['post' => $post, 'moderator' => $moderator] = memberWarningTestPost($author);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $post->thread, 'post' => $post])
        ->callAction('warnAuthor', data: ['level' => '3', 'reason' => 'Beleidigung im Thema'])
        ->assertRedirect($post->url());

    $warning = MemberWarning::query()->sole();
    $activity = Activity::query()->where('log_name', 'forum')->where('description', 'member-warned')->sole();

    expect($warning->user_id)->toBe($author->id)
        ->and($warning->issued_by_id)->toBe($moderator->id)
        ->and($warning->post_id)->toBe($post->id)
        ->and($warning->level)->toBe(3)
        ->and($warning->reason)->toBe('Beleidigung im Thema')
        ->and($warning->is_active)->toBeTrue()
        ->and($warning->issued_at)->not->toBeNull()
        ->and($author->warnings()->count())->toBe(1)
        ->and($activity->causer_id)->toBe($moderator->id)
        ->and($activity->properties->all())->toBe(['warning_id' => $warning->id, 'user_id' => $author->id, 'post_id' => $post->id]);
});

it('rejects a level outside 1 to 5 and a missing reason', function () {
    $author = User::factory()->create();
    ['post' => $post, 'moderator' => $moderator] = memberWarningTestPost($author);

    expect(fn () => app(WarnMember::class)->handle($moderator, $post, 6, 'Grund genug'))->toThrow(ValidationException::class)
        ->and(fn () => app(WarnMember::class)->handle($moderator, $post, 0, 'Grund genug'))->toThrow(ValidationException::class)
        ->and(fn () => app(WarnMember::class)->handle($moderator, $post, 2, ''))->toThrow(ValidationException::class)
        ->and(fn () => app(WarnMember::class)->handle($moderator, $post, 2, str_repeat('x', 256)))->toThrow(ValidationException::class);

    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $post->thread, 'post' => $post])
        ->callAction('warnAuthor', data: ['level' => '6', 'reason' => 'Beleidigung im Thema'])
        ->assertHasActionErrors(['level']);

    expect(MemberWarning::query()->exists())->toBeFalse();
});

it('does not let moderators warn themselves or authors without account', function () {
    $moderator = User::factory()->create();
    ['post' => $own] = memberWarningTestPost($moderator);
    $own->thread->forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    expect(fn () => app(WarnMember::class)->handle($moderator, $own, 1, 'Selbst verwarnt'))->toThrow(ValidationException::class);
    Livewire::actingAs($moderator)->test(ThreadModeration::class, ['thread' => $own->thread, 'post' => $own])
        ->assertActionHidden('warnAuthor');

    ['post' => $guestPost, 'moderator' => $other] = memberWarningTestPost(null);

    expect(fn () => app(WarnMember::class)->handle($other, $guestPost, 1, 'Gast verwarnt'))->toThrow(ValidationException::class);
    Livewire::actingAs($other)->test(ThreadModeration::class, ['thread' => $guestPost->thread, 'post' => $guestPost])
        ->assertActionHidden('warnAuthor');

    expect(MemberWarning::query()->exists())->toBeFalse();
});

it('does not let members without moderation rights warn', function () {
    ['post' => $post] = memberWarningTestPost(User::factory()->create());

    expect(fn () => app(WarnMember::class)->handle(User::factory()->create(), $post, 1, 'Kein Recht dazu'))->toThrow(AuthorizationException::class)
        ->and(MemberWarning::query()->exists())->toBeFalse();
});

it('shows members their own warnings in the account, nowhere else', function () {
    $member = User::factory()->create();
    MemberWarning::factory()->for($member)->create(['level' => 2, 'reason' => 'Doppelposts im Forum']);
    MemberWarning::factory()->for($member)->create(['level' => 1, 'reason' => xss(), 'is_active' => false]);

    $response = $this->actingAs($member)->get(route('account.show'))
        ->assertOk()
        ->assertSee('data-test="account-warnings"', false)
        ->assertSee('Doppelposts im Forum')
        ->assertSee('Stufe 2');
    assertEscaped($response);

    $this->get($member->profileUrl())->assertOk()->assertDontSee('Doppelposts im Forum');
    $this->actingAs(User::factory()->create())->get($member->profileUrl())->assertOk()->assertDontSee('Doppelposts im Forum');
    $this->actingAs(User::factory()->create())->get(route('account.show'))
        ->assertOk()
        ->assertDontSee('data-test="account-warnings"', false)
        ->assertDontSee('Doppelposts im Forum');
});

it('lists the warnings of a member in the backend for admins only', function () {
    $member = User::factory()->create();
    $warning = MemberWarning::factory()->for($member)->create(['reason' => 'Spam im Forum']);

    actingAs(User::factory()->withRole('admin')->create());

    expect(WarningsRelationManager::canViewForRecord($member, EditMember::class))->toBeTrue();
    Livewire::test(WarningsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
        ->assertCanSeeTableRecords([$warning])
        ->assertSee('Spam im Forum');

    actingAs(User::factory()->withRole('chefredaktion')->create());

    expect(WarningsRelationManager::canViewForRecord($member, EditMember::class))->toBeFalse();
});
