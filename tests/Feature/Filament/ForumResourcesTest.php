<?php

use App\Filament\Resources\ForumCategories\ForumCategoryResource;
use App\Filament\Resources\ForumCategories\Pages\CreateForumCategory;
use App\Filament\Resources\ForumCategories\Pages\EditForumCategory;
use App\Filament\Resources\ForumCategories\Pages\ListForumCategories;
use App\Filament\Resources\Forums\ForumResource;
use App\Filament\Resources\Forums\Pages\CreateForum;
use App\Filament\Resources\Forums\Pages\EditForum;
use App\Filament\Resources\Forums\Pages\ListForums;
use App\Forum\ForumAccess;
use App\Forum\ForumSlug;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

function forumTestAdmin(): User
{
    return User::factory()->withRole('admin')->create();
}

it('forbids the editorial team the forum structure', function (string $role) {
    actingAs(User::factory()->withRole($role)->create());

    $this->get(ForumResource::getUrl('index'))->assertForbidden();
    $this->get(ForumCategoryResource::getUrl('index'))->assertForbidden();
})->with(['redakteur', 'chefredaktion']);

it('lets an admin create a forum with moderators and logs it', function () {
    actingAs(forumTestAdmin());
    $category = ForumCategory::factory()->create();
    $moderator = User::factory()->create();

    livewire(CreateForum::class)
        ->fillForm([
            'category_id' => $category->id,
            'name' => 'Raumschiffe',
            'slug' => 'raumschiffe',
            'description' => 'Alles zu Schiffen',
            'points_per_post' => 20,
            'polls_allowed' => true,
            'access' => ForumAccess::Moderators->value,
            'moderators' => [$moderator->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $forum = Forum::query()->where('slug', 'raumschiffe')->firstOrFail();
    expect($forum->moderators()->pluck('users.id')->all())->toBe([$moderator->id])
        ->and($forum->points_per_post)->toBe(20)
        ->and($forum->access)->toBe(ForumAccess::Moderators)
        ->and($forum->locally_modified_at)->not->toBeNull()
        ->and(Activity::query()->where('log_name', 'forum')->where('subject_id', $forum->id)->exists())->toBeTrue()
        ->and(json_encode(Activity::query()->get()->toArray()))->not->toContain('Alles zu Schiffen');
});

it('rejects reserved, taken and malformed slugs', function (string $slug) {
    actingAs(forumTestAdmin());
    Forum::factory()->create(['slug' => 'belegt']);
    $category = ForumCategory::factory()->create();

    livewire(CreateForum::class)
        ->fillForm(['category_id' => $category->id, 'name' => 'Test', 'slug' => $slug, 'points_per_post' => 50, 'access' => 'all'])
        ->call('create')
        ->assertHasFormErrors(['slug']);
})->with(['thema', 'neues-thema', 'belegt', 'Gross Klein']);

it('validates points per post between 0 and 1000', function (int $points, bool $valid) {
    actingAs(forumTestAdmin());
    $category = ForumCategory::factory()->create();

    $t = livewire(CreateForum::class)
        ->fillForm(['category_id' => $category->id, 'name' => 'Punkte', 'slug' => 'punkte', 'points_per_post' => $points, 'access' => 'all'])
        ->call('create');
    $valid ? $t->assertHasNoFormErrors() : $t->assertHasFormErrors(['points_per_post']);
})->with([[-1, false], [0, true], [1000, true], [1001, false]]);

it('keeps the own slug when editing and sets locally_modified_at', function () {
    actingAs(forumTestAdmin());
    $forum = Forum::factory()->create(['name' => 'Alt', 'slug' => 'alt', 'locally_modified_at' => null]);

    livewire(EditForum::class, ['record' => $forum->getKey()])
        ->fillForm(['name' => 'Neu'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($forum->fresh()->name)->toBe('Neu')
        ->and($forum->fresh()->slug)->toBe('alt')
        ->and($forum->fresh()->locally_modified_at)->not->toBeNull()
        ->and(Activity::query()->where('log_name', 'forum')->where('subject_id', $forum->id)->exists())->toBeTrue();
});

it('ignores the own record when building a slug', function () {
    $forum = Forum::factory()->create(['slug' => 'raumschiffe']);

    expect(ForumSlug::for('Raumschiffe'))->toBe('raumschiffe-1')
        ->and(ForumSlug::for('Raumschiffe', $forum->id))->toBe('raumschiffe');
});

it('assigns and changes moderators via the pivot', function () {
    actingAs(forumTestAdmin());
    $forum = Forum::factory()->create();
    [$a, $b] = User::factory()->count(2)->create();

    livewire(EditForum::class, ['record' => $forum->getKey()])->fillForm(['moderators' => [$a->id]])->call('save');
    expect($forum->moderators()->pluck('users.id')->all())->toBe([$a->id]);

    livewire(EditForum::class, ['record' => $forum->getKey()])->fillForm(['moderators' => [$b->id]])->call('save');
    expect($forum->moderators()->pluck('users.id')->all())->toBe([$b->id]);
});

it('offers only non-anonymized members, searched by nickname, as moderators', function () {
    actingAs(forumTestAdmin());
    User::factory()->create(['name' => 'Sternenfahrer']);
    $gone = User::factory()->anonymized()->create();
    $forum = Forum::factory()->create();

    $component = livewire(EditForum::class, ['record' => $forum->getKey()]);
    $select = $component->instance()->getSchema('form')->getComponent('moderators');

    $results = $select->getSearchResults('Sternen');
    expect(array_values($results))->toContain('Sternenfahrer');
    expect(array_values($select->getSearchResults($gone->name)))->not->toContain($gone->name);
});

it('blocks deleting a forum that has threads and deletes an empty one', function () {
    actingAs(forumTestAdmin());
    $full = ForumThread::factory()->create()->forum;
    $empty = Forum::factory()->create();

    livewire(EditForum::class, ['record' => $full->getKey()])
        ->callAction('delete')
        ->assertNotified('Erst Themen verschieben.');
    expect(Forum::find($full->id))->not->toBeNull();

    livewire(EditForum::class, ['record' => $empty->getKey()])->callAction('delete');
    expect(Forum::find($empty->id))->toBeNull();
});

it('blocks deleting a forum with only trashed threads', function () {
    actingAs(forumTestAdmin());
    $thread = ForumThread::factory()->create();
    $thread->delete();

    livewire(ListForums::class)
        ->callAction(TestAction::make('delete')->table($thread->forum))
        ->assertNotified('Erst Themen verschieben.');
    expect(Forum::find($thread->forum_id))->not->toBeNull();
});

it('blocks deleting a category whose forums have threads', function () {
    actingAs(forumTestAdmin());
    $full = ForumThread::factory()->create()->forum->category;
    $empty = ForumCategory::factory()->create();

    livewire(EditForumCategory::class, ['record' => $full->getKey()])
        ->callAction('delete')
        ->assertNotified('Erst Themen verschieben.');
    livewire(EditForumCategory::class, ['record' => $empty->getKey()])->callAction('delete');

    expect(ForumCategory::find($full->id))->not->toBeNull()->and(ForumCategory::find($empty->id))->toBeNull();
});

it('creates and edits a category and sets locally_modified_at', function () {
    actingAs(forumTestAdmin());

    livewire(CreateForumCategory::class)
        ->fillForm(['name' => 'Allgemein', 'description' => 'Rund um den Verein'])
        ->call('create')
        ->assertHasNoFormErrors();
    $category = ForumCategory::query()->where('name', 'Allgemein')->firstOrFail();
    expect($category->locally_modified_at)->not->toBeNull();

    $category->update(['locally_modified_at' => null]);
    livewire(EditForumCategory::class, ['record' => $category->getKey()])
        ->fillForm(['name' => 'Allgemeines'])->call('save');

    expect($category->fresh()->locally_modified_at)->not->toBeNull()
        ->and(Activity::query()->where('log_name', 'forum')->where('subject_type', ForumCategory::class)->count())->toBe(2);
});

it('reorders forums only within a filtered category and marks only moved forums', function () {
    actingAs(forumTestAdmin());
    $category = ForumCategory::factory()->create();
    $first = Forum::factory()->for($category, 'category')->create(['position' => 1, 'locally_modified_at' => null]);
    $second = Forum::factory()->for($category, 'category')->create(['position' => 2, 'locally_modified_at' => null]);
    $third = Forum::factory()->for($category, 'category')->create(['position' => 3, 'locally_modified_at' => null]);
    $other = Forum::factory()->create(['position' => 7, 'locally_modified_at' => null]);

    // Without a category filter reordering is not available: nothing changes.
    livewire(ListForums::class)->call('reorderTable', [$third->id, $second->id, $first->id, $other->id]);
    expect($first->fresh()->position)->toBe(1)->and($other->fresh()->position)->toBe(7);

    livewire(ListForums::class)
        ->filterTable('category_id', $category->id)
        ->call('reorderTable', [$first->id, $third->id, $second->id]);

    expect($first->fresh()->position)->toBe(1)
        ->and($third->fresh()->position)->toBe(2)
        ->and($second->fresh()->position)->toBe(3)
        ->and($first->fresh()->locally_modified_at)->toBeNull()
        ->and($second->fresh()->locally_modified_at)->not->toBeNull()
        ->and($third->fresh()->locally_modified_at)->not->toBeNull()
        ->and($other->fresh()->position)->toBe(7)
        ->and($other->fresh()->locally_modified_at)->toBeNull();
});

it('sets locally_modified_at when categories are reordered by drag and drop', function () {
    actingAs(forumTestAdmin());
    $a = ForumCategory::factory()->create(['position' => 1, 'locally_modified_at' => null]);
    $b = ForumCategory::factory()->create(['position' => 2, 'locally_modified_at' => null]);

    livewire(ListForumCategories::class)->call('reorderTable', [$b->id, $a->id]);

    expect($b->fresh()->position)->toBeLessThan($a->fresh()->position)
        ->and($a->fresh()->locally_modified_at)->not->toBeNull()
        ->and($b->fresh()->locally_modified_at)->not->toBeNull();
});

it('lets moderators added by an admin moderate at once and keeps legacy assignments pending', function () {
    actingAs(forumTestAdmin());
    $forum = Forum::factory()->create();
    [$added, $legacy, $confirmedLater] = User::factory()->count(3)->claimed()->create();
    $forum->moderators()->attach([$legacy->id, $confirmedLater->id]);

    livewire(EditForum::class, ['record' => $forum->getKey()])
        ->assertSee('Vorgemerkt aus dem Altsystem')
        ->assertFormSet(['moderators' => []])
        ->fillForm(['name' => 'Anders benannt', 'moderators' => [$added->id, $confirmedLater->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    $confirmed = DB::table('forum_moderator')->where('forum_id', $forum->id)->pluck('confirmed_at', 'user_id');
    expect($forum->refresh()->isModeratedBy($added))->toBeTrue()
        ->and($forum->isModeratedBy($confirmedLater))->toBeTrue()
        ->and($forum->isModeratedBy($legacy))->toBeFalse()
        ->and($confirmed[$legacy->id])->toBeNull()
        ->and($confirmed[$added->id])->not->toBeNull();

    // Removing a confirmed moderator leaves the pending assignment alone.
    livewire(EditForum::class, ['record' => $forum->getKey()])
        ->fillForm(['moderators' => [$added->id]])
        ->call('save');

    expect(DB::table('forum_moderator')->where('forum_id', $forum->id)->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$added->id, $legacy->id])->sort()->values()->all());
});
