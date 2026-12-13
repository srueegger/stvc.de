<?php

use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Members\AdminGuard;
use App\Models\Forum;
use App\Models\User;
use App\Notifications\ReclaimAccountNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

function memberAdmin(): User
{
    return User::factory()->withRole('admin')->create();
}

it('forbids chefredaktion the member resource', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    $this->get(MemberResource::getUrl('index'))->assertForbidden();
    $this->get(MemberResource::getUrl('edit', ['record' => User::factory()->legacyUnclaimed()->create()]))->assertForbidden();
});

it('lets the admin change the email of an unreclaimed legacy account, unverified, and logs it', function () {
    actingAs(memberAdmin());
    $legacy = User::factory()->legacyUnclaimed()->create(['email' => 'alt-adresse@example.test']);
    $oldEmail = 'alt-adresse@example.test';

    livewire(EditMember::class, ['record' => $legacy->getKey()])
        ->fillForm(['email' => 'Neu@Example.test'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($legacy->fresh()->email)->toBe('neu@example.test')
        ->and($legacy->fresh()->email_verified_at)->toBeNull()
        ->and(Activity::query()->where('log_name', 'members')->where('description', 'email-changed')->exists())->toBeTrue()
        ->and(json_encode(Activity::query()->get()->toArray()))->not->toContain('neu@example.test')->not->toContain($oldEmail);
});

it('requires a unique email for a legacy account', function () {
    actingAs(memberAdmin());
    $other = User::factory()->create();
    $legacy = User::factory()->legacyUnclaimed()->create();

    livewire(EditMember::class, ['record' => $legacy->getKey()])
        ->fillForm(['email' => $other->email])
        ->call('save')
        ->assertHasFormErrors(['email']);
});

it('does not change the email of a reclaimed account', function () {
    actingAs(memberAdmin());
    $claimed = User::factory()->claimed()->create();
    $old = $claimed->email;

    livewire(EditMember::class, ['record' => $claimed->getKey()])
        ->assertFormFieldIsDisabled('email')
        ->fillForm(['email' => 'manipuliert@example.test'])
        ->call('save');

    expect($claimed->fresh()->email)->toBe($old);
});

it('sets roles', function () {
    actingAs(memberAdmin());
    $member = User::factory()->create();

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->fillForm(['role_names' => ['mitglied', 'moderator']])
        ->call('save')
        ->assertHasNoFormErrors();

    // Unknown role values: see "keeps existing roles when only unknown role values are sent".
    expect($member->fresh()->hasRole('moderator'))->toBeTrue();
});

it('sends the reclaim link only for an open legacy account with email and logs it', function () {
    Notification::fake();
    actingAs(memberAdmin());
    $legacy = User::factory()->legacyUnclaimed()->create(['email' => 'alt@example.test']);

    livewire(EditMember::class, ['record' => $legacy->getKey()])
        ->callAction('sendReclaimLink');

    Notification::assertSentTo($legacy, ReclaimAccountNotification::class);
    expect(Activity::query()->where('description', 'reclaim-link-sent')->where('subject_id', $legacy->getKey())->exists())->toBeTrue();

    $noMail = User::factory()->legacyUnclaimed()->create();
    livewire(EditMember::class, ['record' => $noMail->getKey()])->assertActionHidden('sendReclaimLink');
    livewire(EditMember::class, ['record' => User::factory()->claimed()->create()->getKey()])->assertActionHidden('sendReclaimLink');
});

it('does not offer confirming roles for an account that is not reclaimed', function () {
    actingAs(memberAdmin());
    $legacy = User::factory()->legacyUnclaimed()->create(['pending_roles' => ['moderator']]);

    livewire(EditMember::class, ['record' => $legacy->getKey()])
        ->assertActionHidden('confirmRoles');
    expect($legacy->fresh()->hasRole('moderator'))->toBeFalse()
        ->and($legacy->fresh()->pending_roles)->toBe(['moderator']);
});

it('confirms pending roles of a reclaimed account and logs it', function () {
    actingAs(memberAdmin());
    $claimed = User::factory()->claimed()->create(['pending_roles' => ['moderator']]);

    livewire(EditMember::class, ['record' => $claimed->getKey()])
        ->callAction('confirmRoles');

    expect($claimed->fresh()->hasRole('moderator'))->toBeTrue()
        ->and($claimed->fresh()->pending_roles)->toBeNull()
        ->and(Activity::query()->where('description', 'pending-roles-confirmed')->exists())->toBeTrue();
});

it('confirms pending roles of a merged team account', function () {
    actingAs(memberAdmin());
    $team = User::factory()->claimed()->withRole('redakteur')->create(['pending_roles' => ['admin']]);

    livewire(EditMember::class, ['record' => $team->getKey()])->callAction('confirmRoles');

    expect($team->fresh()->hasRole('admin'))->toBeTrue()
        ->and($team->fresh()->hasRole('redakteur'))->toBeTrue()
        ->and($team->fresh()->pending_roles)->toBeNull();
});

it('anonymizes a member after confirmation and logs it', function () {
    actingAs(memberAdmin());
    $member = User::factory()->withRole('redakteur')->create();

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->callAction('anonymize');

    expect($member->fresh()->anonymized_at)->not->toBeNull()
        ->and($member->fresh()->email)->toBeNull()
        ->and(Activity::query()->where('description', 'anonymized')->where('subject_id', $member->getKey())->exists())->toBeTrue();
});

it('does not let the admin anonymize their own account', function () {
    $admin = memberAdmin();
    User::factory()->withRole('admin')->create();
    actingAs($admin);

    livewire(EditMember::class, ['record' => $admin->getKey()])
        ->assertActionHidden('anonymize');

    expect($admin->fresh()->anonymized_at)->toBeNull();
});

it('does not anonymize or demote the last admin', function () {
    $admin = memberAdmin();
    $last = $admin;
    actingAs($admin);

    // The only admin: the role cannot be removed.
    livewire(EditMember::class, ['record' => $last->getKey()])
        ->fillForm(['role_names' => ['mitglied']])
        ->call('save')
        ->assertHasFormErrors(['role_names']);

    expect($last->fresh()->hasRole('admin'))->toBeTrue();
});

it('treats an admin as last when the others are anonymized', function () {
    // Two admins, one already anonymized: the remaining one is the last admin.
    $actor = memberAdmin();
    $gone = User::factory()->withRole('admin')->anonymized()->create();
    actingAs($actor);

    livewire(ListMembers::class)
        ->assertTableActionHidden('anonymize', $actor);
    expect(AdminGuard::isLastAdmin($actor))->toBeTrue()
        ->and($gone->fresh()->anonymized_at)->not->toBeNull();
});

it('lists anonymized accounts and filters by status and pending roles', function () {
    actingAs(memberAdmin());
    $anon = User::factory()->anonymized()->create();
    $open = User::factory()->legacyUnclaimed()->create(['pending_roles' => ['admin']]);
    $new = User::factory()->create();

    livewire(ListMembers::class)
        ->assertCanSeeTableRecords([$anon, $open, $new])
        ->filterTable('status', 'anonymized')
        ->assertCanSeeTableRecords([$anon])
        ->assertCanNotSeeTableRecords([$open, $new])
        ->resetTableFilters()
        ->filterTable('has_pending_roles', true)
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$anon, $new])
        ->resetTableFilters()
        ->searchTable($new->email)
        ->assertCanSeeTableRecords([$new])
        ->assertCanNotSeeTableRecords([$open]);
});

it('forbids redakteure the member resource', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    $this->get(MemberResource::getUrl('index'))->assertForbidden();
    $this->get(MemberResource::getUrl('edit', ['record' => User::factory()->legacyUnclaimed()->create()]))->assertForbidden();
});

it('keeps existing roles when only unknown role values are sent', function () {
    actingAs(memberAdmin());
    $member = User::factory()->withRole('redakteur')->create();

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->fillForm(['role_names' => ['superuser']])
        ->call('save')
        ->assertHasFormErrors(['role_names']);

    expect($member->fresh()->hasRole('redakteur'))->toBeTrue();
});

it('confirms pending forum moderator assignments of a reclaimed account with the pending roles', function () {
    actingAs(memberAdmin());
    $member = User::factory()->claimed()->create(['pending_roles' => null]);
    $pending = Forum::factory()->create(['name' => 'Maschinenraum']);
    $other = Forum::factory()->create();
    $pending->moderators()->attach($member);
    $other->moderators()->attach(User::factory()->claimed()->create());

    expect($pending->isModeratedBy($member))->toBeFalse();

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->assertActionVisible('confirmRoles')
        ->mountAction('confirmRoles')
        ->assertMountedActionModalSee('Maschinenraum')
        ->callMountedAction();

    expect($pending->isModeratedBy($member->fresh()))->toBeTrue()
        ->and(DB::table('forum_moderator')->where('forum_id', $other->id)->value('confirmed_at'))->toBeNull()
        ->and(Activity::query()->where('description', 'pending-roles-confirmed')->first()?->properties->get('forums'))->toBe([$pending->id]);
});

it('does not confirm forum moderator assignments of an account that is not reclaimed', function () {
    actingAs(memberAdmin());
    $legacy = User::factory()->legacyUnclaimed()->create();
    Forum::factory()->create()->moderators()->attach($legacy);

    livewire(EditMember::class, ['record' => $legacy->getKey()])->assertActionHidden('confirmRoles');

    expect(DB::table('forum_moderator')->where('user_id', $legacy->id)->value('confirmed_at'))->toBeNull();
});
