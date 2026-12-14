<?php

use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\RelationManagers\PointTransactionsRelationManager;
use App\Models\PointTransaction;
use App\Models\User;
use App\Points\PointReason;
use App\Points\Points;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

it('an admin corrects points with a reason and a log entry', function () {
    $admin = User::factory()->withRole('admin')->create();
    $member = User::factory()->create(['points' => 100]);
    actingAs($admin);

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->callAction('adjustPoints', ['amount' => -40, 'reason' => 'Doppelt gebucht'])
        ->assertHasNoActionErrors();

    $booking = PointTransaction::query()->where('user_id', $member->id)->sole();
    expect($member->fresh()->points)->toBe(60)
        ->and($booking->reason)->toBe(PointReason::Adjustment)
        ->and($booking->by_id)->toBe($admin->id)
        ->and($booking->note)->toBe('Doppelt gebucht')
        ->and(Activity::query()->where('log_name', 'members')->where('description', 'points-adjusted')->where('subject_id', $member->id)->exists())->toBeTrue();

    foreach ([[0, 'x', 'amount'], [100001, 'x', 'amount'], [5, '', 'reason'], [5, str_repeat('a', 256), 'reason']] as [$amount, $reason, $field]) {
        livewire(EditMember::class, ['record' => $member->getKey()])
            ->callAction('adjustPoints', ['amount' => $amount, 'reason' => $reason])
            ->assertHasActionErrors([$field]);
    }

    expect(PointTransaction::count())->toBe(1);
});

it('an admin grants bonus points which raise the character points', function () {
    $admin = User::factory()->withRole('admin')->create();
    $member = User::factory()->claimed()->create(['bonus_points' => 1, 'character_points' => 0]);
    actingAs($admin);

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->callAction('grantBonus', ['amount' => 3, 'reason' => 'Wettbewerb'])
        ->assertHasNoActionErrors();

    expect($member->fresh()->bonus_points)->toBe(4)
        ->and($member->fresh()->character_points)->toBeGreaterThan(0)
        ->and(Activity::query()->where('log_name', 'members')->where('description', 'bonus-points-changed')->where('subject_id', $member->id)->exists())->toBeTrue();

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->callAction('grantBonus', ['amount' => -5, 'reason' => 'Zu viel'])
        ->assertHasActionErrors(['amount']);
    livewire(EditMember::class, ['record' => $member->getKey()])
        ->callAction('grantBonus', ['amount' => 0, 'reason' => 'Nichts'])
        ->assertHasActionErrors(['amount']);

    livewire(EditMember::class, ['record' => $member->getKey()])
        ->callAction('grantBonus', ['amount' => -4, 'reason' => 'Zurückgenommen'])
        ->assertHasNoActionErrors();
    expect($member->fresh()->bonus_points)->toBe(0);
});

it('editors without admin role cannot use the actions', function () {
    $member = User::factory()->create(['points' => 10, 'bonus_points' => 0]);

    foreach (['redakteur', 'chefredaktion', 'moderator'] as $role) {
        actingAs(User::factory()->withRole($role)->create());
        $this->get(MemberResource::getUrl('edit', ['record' => $member]))->assertForbidden();
    }

    // Even with a page at hand the action guard holds (an admin that is not confirmed).
    actingAs(User::factory()->withRole('admin')->unverified()->create());
    livewire(EditMember::class, ['record' => $member->getKey()])
        ->assertActionHidden('adjustPoints')
        ->assertActionHidden('grantBonus');

    expect($member->fresh()->points)->toBe(10)->and(PointTransaction::count())->toBe(0);
});

it('the relation manager lists bookings', function () {
    $admin = User::factory()->withRole('admin')->create();
    $member = User::factory()->create();
    $other = User::factory()->create();
    $old = Points::adjust($member, 10, PointReason::Adjustment, $admin, 'Erste Notiz');
    $old->forceFill(['created_at' => now()->subDay()])->save();
    $new = Points::adjust($member, 20, PointReason::Bonus, $admin, 'Zweite Notiz');
    $foreign = Points::adjust($other, 30, PointReason::Adjustment, $admin, 'Fremde Notiz');
    actingAs($admin);

    livewire(PointTransactionsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertSee('Zweite Notiz')
        ->assertTableActionDoesNotExist('delete');
});
