<?php

use App\Community\Friends\FriendLevel;
use App\Community\Friends\Friendships;
use App\Livewire\Account\FriendRequests;
use App\Livewire\Community\FriendshipButton;
use App\Members\AnonymizeMember;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Calls the service; the exception message is what the member sees. */
function friendsTestService(): Friendships
{
    return app(Friendships::class);
}

function friendsTestRejection(callable $action): string
{
    try {
        $action();
    } catch (ValidationException $e) {
        return collect($e->errors())->flatten()->first();
    }

    return '';
}

/** A confirmed friendship of the given level. */
function friendsTestFriends(User $a, User $b, int $level = 1): Friendship
{
    return Friendship::factory()->between($a, $b)->level($level)->create();
}

it('a request and its acceptance create level 1 and count for both', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();

    $friendship = friendsTestService()->request($anna, $ben);

    expect($friendship->level)->toBe(0)
        ->and($friendship->user_id)->toBe(min($anna->id, $ben->id))
        ->and($friendship->friend_id)->toBe(max($anna->id, $ben->id))
        ->and($friendship->pending_by_id)->toBe($anna->id)
        ->and($friendship->requested_at)->not->toBeNull()
        ->and($friendship->confirmed_at)->toBeNull()
        ->and($anna->confirmedFriendsCount())->toBe(0)
        ->and($ben->pendingFriendRequestsCount())->toBe(1)
        ->and($anna->pendingFriendRequestsCount())->toBe(0);

    friendsTestService()->accept($ben, $friendship);

    $friendship->refresh();
    expect($friendship->level)->toBe(1)
        ->and($friendship->pending_by_id)->toBeNull()
        ->and($friendship->confirmed_at)->not->toBeNull()
        ->and($anna->confirmedFriendsCount())->toBe(1)
        ->and($ben->confirmedFriendsCount())->toBe(1)
        ->and($ben->pendingFriendRequestsCount())->toBe(0)
        // 100 per friend / 5.7238 = 17 character points for both.
        ->and($anna->fresh()->character_points)->toBe(17)
        ->and($ben->fresh()->character_points)->toBe(17)
        ->and(Friendship::count())->toBe(1);
});

it('deepening asks the other side and raises one level up to 5', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $friendship = friendsTestFriends($anna, $ben, 1);
    $confirmedAt = $friendship->confirmed_at;

    // Either side may ask; the level stays until the other side agrees.
    foreach ([2, 3, 4, 5] as $level) {
        [$asking, $agreeing] = $level % 2 === 0 ? [$ben, $anna] : [$anna, $ben];

        $friendship = friendsTestService()->request($asking, $agreeing);
        expect($friendship->level)->toBe($level - 1)
            ->and($friendship->pending_by_id)->toBe($asking->id)
            ->and($agreeing->pendingFriendRequestsCount())->toBe(1);

        friendsTestService()->accept($agreeing, $friendship);
        expect($friendship->fresh()->level)->toBe($level);
    }

    $friendship->refresh();
    expect($friendship->confirmed_at->equalTo($confirmedAt))->toBeTrue()
        ->and(friendsTestRejection(fn () => friendsTestService()->request($anna, $ben)))->toBe('Ihr habt bereits die höchste Stufe der Freundschaft erreicht.')
        ->and($anna->confirmedFriendsCount())->toBe(1);
});

it('declining a deepening keeps the level', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $friendship = friendsTestFriends($anna, $ben, 2);
    $friendship = friendsTestService()->request($anna, $ben);

    friendsTestService()->decline($ben, $friendship);

    $friendship->refresh();
    expect($friendship->level)->toBe(2)
        ->and($friendship->pending_by_id)->toBeNull()
        ->and($anna->confirmedFriendsCount())->toBe(1);

    // Taking it back works the same.
    $friendship = friendsTestService()->request($ben, $anna);
    friendsTestService()->cancel($ben, $friendship);

    expect($friendship->fresh()->level)->toBe(2)
        ->and($friendship->fresh()->pending_by_id)->toBeNull();
});

it('declining a first request removes it', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $cleo = User::factory()->create();

    friendsTestService()->decline($ben, friendsTestService()->request($anna, $ben));
    friendsTestService()->cancel($anna, friendsTestService()->request($anna, $cleo));

    expect(Friendship::count())->toBe(0)
        ->and(friendsTestService()->between($anna, $ben))->toBeNull()
        // Afterwards a new request is possible.
        ->and(friendsTestService()->request($ben, $anna)->pending_by_id)->toBe($ben->id);
});

it('ending removes the friendship and refreshes both standings', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $friendship = friendsTestFriends($anna, $ben, 3);
    $anna->update(['character_points' => 500]);
    $ben->update(['character_points' => 500]);

    friendsTestService()->end($anna, $friendship);

    expect(Friendship::count())->toBe(0)
        ->and($anna->confirmedFriendsCount())->toBe(0)
        ->and($anna->fresh()->character_points)->toBe(0)
        ->and($ben->fresh()->character_points)->toBe(0)
        ->and(friendsTestService()->between($ben, $anna))->toBeNull();
});

it('it rejects requests to oneself, unclaimed, anonymized or unverified members and duplicates', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $unclaimed = User::factory()->legacyUnclaimed()->create();
    $unverified = User::factory()->unverified()->create();
    $anonymized = User::factory()->create();
    app(AnonymizeMember::class)->handle($anonymized);

    expect(friendsTestRejection(fn () => friendsTestService()->request($anna, $anna)))->toBe('Du kannst dich nicht mit dir selbst befreunden.')
        ->and(friendsTestRejection(fn () => friendsTestService()->request($anna, $unclaimed)))->toBe('Mit diesem Mitglied kannst du dich nicht befreunden.')
        ->and(friendsTestRejection(fn () => friendsTestService()->request($anna, $anonymized->fresh())))->toBe('Mit diesem Mitglied kannst du dich nicht befreunden.')
        ->and(friendsTestRejection(fn () => friendsTestService()->request($anna, $unverified)))->toBe('Mit diesem Mitglied kannst du dich nicht befreunden.')
        ->and(friendsTestRejection(fn () => friendsTestService()->request($unverified, $anna)))->toBe('Bestätige zuerst deine E-Mail-Adresse, um Freundschaften zu schliessen.')
        ->and(Friendship::count())->toBe(0);

    friendsTestService()->request($anna, $ben);

    expect(friendsTestRejection(fn () => friendsTestService()->request($anna, $ben)))->toBe('Du hast bereits eine offene Anfrage an dieses Mitglied gestellt.')
        ->and(Friendship::count())->toBe(1);
});

it('a requested member cannot request back but can accept', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $friendship = friendsTestService()->request($anna, $ben);

    expect(friendsTestRejection(fn () => friendsTestService()->request($ben, $anna)))->toBe('Dieses Mitglied hat dir bereits eine Anfrage gestellt. Nimm sie an oder lehne sie ab.')
        ->and(friendsTestRejection(fn () => friendsTestService()->accept($anna, $friendship)))->toBe('Du kannst deine eigene Anfrage nicht annehmen.')
        ->and(friendsTestRejection(fn () => friendsTestService()->decline($anna, $friendship)))->toBe('Du kannst deine eigene Anfrage nicht ablehnen.')
        ->and(friendsTestRejection(fn () => friendsTestService()->cancel($ben, $friendship)))->toBe('Das ist nicht deine Anfrage.');

    friendsTestService()->accept($ben, $friendship);

    expect($friendship->fresh()->level)->toBe(1);
});

it('refuses actions without an open request or friendship', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $friendship = friendsTestFriends($anna, $ben, 2);
    $pending = friendsTestService()->request($anna, User::factory()->create());

    expect(friendsTestRejection(fn () => friendsTestService()->accept($ben, $friendship)))->toBe('Es gibt keine offene Anfrage.')
        ->and(friendsTestRejection(fn () => friendsTestService()->end($anna, $pending)))->toBe('Ihr seid noch nicht befreundet.');
});

it('only the two members can act on their friendship', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $stranger = User::factory()->create();
    $pending = friendsTestService()->request($anna, $ben);
    $confirmed = friendsTestFriends($anna, User::factory()->create());

    foreach (['accept' => $pending, 'decline' => $pending, 'cancel' => $pending, 'end' => $confirmed] as $method => $friendship) {
        expect(fn () => friendsTestService()->{$method}($stranger, $friendship))->toThrow(AuthorizationException::class);
    }

    expect($pending->fresh()->level)->toBe(0)
        ->and(Friendship::count())->toBe(2);

    // The same through the pages: a stranger gets a 403.
    Livewire::actingAs($stranger)->test(FriendRequests::class)->call('accept', $pending->id)->assertForbidden();
    Livewire::actingAs($stranger)->test(FriendRequests::class)->call('decline', $pending->id)->assertForbidden();
    Livewire::actingAs($stranger)->test(FriendRequests::class)->call('cancel', $pending->id)->assertForbidden();
    expect($pending->fresh()->pending_by_id)->toBe($anna->id);
});

it('the button follows the state of the friendship', function () {
    $anna = User::factory()->create(['name' => 'Anna']);
    $ben = User::factory()->create(['name' => 'Ben']);

    $button = Livewire::actingAs($anna)->test(FriendshipButton::class, ['member' => $ben])
        ->assertSee('Freundschaft anfragen')
        ->call('request')
        ->assertSee('Anfrage gestellt')
        ->assertSee('Anfrage zurücknehmen')
        ->assertDontSee('Freundschaft anfragen')
        ->call('cancel')
        ->assertSee('Freundschaft anfragen');

    $button->call('request');
    $friendship = friendsTestService()->between($anna, $ben);

    Livewire::actingAs($ben)->test(FriendshipButton::class, ['member' => $anna])
        ->assertSee('Annehmen')
        ->assertSee('Ablehnen')
        ->call('accept')
        ->assertSee('Stufe 1')
        ->assertSee('Freundschaft vertiefen')
        ->call('request')
        ->assertSee('Vertiefung angefragt')
        ->call('cancel')
        ->assertSee('Freundschaft vertiefen')
        // Ending asks first and keeps the friendship until confirmed.
        ->call('askEnd')
        ->assertSee('Wirklich beenden')
        ->call('abortEnd')
        ->assertDontSee('Wirklich beenden');

    expect($friendship->fresh()->level)->toBe(1);

    Livewire::actingAs($ben)->test(FriendshipButton::class, ['member' => $anna])
        ->call('askEnd')
        ->call('confirmEnd')
        ->assertSee('Freundschaft anfragen');

    expect(Friendship::count())->toBe(0);
});

it('shows no button to guests, to oneself or for closed profiles', function () {
    $anna = User::factory()->create();
    $unclaimed = User::factory()->legacyUnclaimed()->create();

    Livewire::test(FriendshipButton::class, ['member' => $anna])->assertDontSee('Freundschaft anfragen');
    Livewire::actingAs($anna)->test(FriendshipButton::class, ['member' => $anna])->assertDontSee('Freundschaft anfragen');
    Livewire::actingAs($anna)->test(FriendshipButton::class, ['member' => $unclaimed])->assertDontSee('Freundschaft anfragen');
});

it('lists the requests on the own account page', function () {
    $anna = User::factory()->create(['name' => 'Anna']);
    $ben = User::factory()->create(['name' => 'Ben']);
    $cleo = User::factory()->create(['name' => 'Cleo']);
    friendsTestService()->request($ben, $anna);
    friendsTestService()->request($anna, $cleo);

    $this->get('/konto/freunde')->assertRedirect();

    $page = Livewire::actingAs($anna)->test(FriendRequests::class)
        ->assertSee('Ben')
        ->assertSee('Cleo');

    $page->call('accept', friendsTestService()->between($anna, $ben)->id)->assertDontSee('Annehmen');
    expect($anna->confirmedFriendsCount())->toBe(1);

    $page->call('cancel', friendsTestService()->between($anna, $cleo)->id);
    expect(friendsTestService()->between($anna, $cleo))->toBeNull();
});

it('answers a stale request on the requests page with a message instead of a 404', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $friendship = friendsTestService()->request($ben, $anna);
    $page = Livewire::actingAs($anna)->test(FriendRequests::class)->assertSee('Annehmen');

    // The requester takes the request back while the page is open.
    friendsTestService()->cancel($ben, $friendship);

    foreach (['accept', 'decline'] as $action) {
        $page->call($action, $friendship->id)
            ->assertOk()
            ->assertSee('Diese Freundschaft gibt es nicht mehr.');
    }

    // A deepening taken back: the row stays, there is just no open request any more.
    $confirmed = friendsTestFriends($anna, $ben, 2);
    $deepening = friendsTestService()->request($ben, $anna);
    $page = Livewire::actingAs($anna)->test(FriendRequests::class);
    friendsTestService()->cancel($ben, $deepening);

    $page->call('accept', $confirmed->id)->assertOk()->assertSee('Es gibt keine offene Anfrage.');
    expect($confirmed->fresh()->level)->toBe(2);
});

it('does not break on a level 5 row with a pending request', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    Friendship::factory()->between($anna, $ben)->level(5)->pendingBy($ben)->create();

    Livewire::actingAs($anna)->test(FriendRequests::class)->assertOk()->assertSee('Annehmen');
    Livewire::actingAs($anna)->test(FriendshipButton::class, ['member' => $ben])->assertOk()->assertSee('vertiefen');
});

it('the friends page lists confirmed friends by level and hides closed profiles', function () {
    $owner = User::factory()->create(['name' => 'Kapitaen']);
    $low = User::factory()->create(['name' => 'Zora']);
    $high = User::factory()->create(['name' => 'Yuri']);
    $other = User::factory()->create(['name' => 'Alpha']);
    $stranger = User::factory()->create(['name' => 'Fremder']);
    friendsTestFriends($owner, $low, 1);
    friendsTestFriends($owner, $high, 5);
    friendsTestFriends($owner, $other, 5);
    friendsTestFriends($other, $stranger, 2);
    friendsTestService()->request(User::factory()->create(['name' => 'Offen']), $owner);

    $this->get('/mitglieder/Kapitaen/freunde')
        ->assertOk()
        ->assertSeeInOrder(['Alpha', 'Yuri', 'Zora'])
        ->assertSee('Tiefste Freundschaft')
        ->assertSee('Freundschaft')
        ->assertDontSee('Fremder')
        ->assertDontSee('Offen');

    $closed = User::factory()->legacyUnclaimed()->create(['name' => 'Altkapitaen']);
    $this->get('/mitglieder/Altkapitaen/freunde')->assertNotFound();
    $this->get('/mitglieder/Niemand/freunde')->assertNotFound();
    $this->get($closed->profileUrl())->assertOk()->assertDontSee('Alle Freunde');
});

it('paginates the friends page by 50', function () {
    $owner = User::factory()->create(['name' => 'Kapitaen']);
    foreach (User::factory()->count(51)->create() as $friend) {
        friendsTestFriends($owner, $friend);
    }

    $this->get('/mitglieder/Kapitaen/freunde')->assertOk()->assertSee('page=2', false);
    $this->get('/mitglieder/Kapitaen/freunde?page=2')->assertOk();
    $this->get('/mitglieder/Kapitaen/freunde?page=3')->assertNotFound();
});

it('shows the friends section on the profile', function () {
    $owner = User::factory()->create(['name' => 'Kapitaen']);
    foreach (range(1, 9) as $i) {
        friendsTestFriends($owner, User::factory()->create(['name' => "Freund {$i}"]), $i === 9 ? 5 : 1);
    }

    $this->get('/mitglieder/Kapitaen')
        ->assertOk()
        ->assertSee('Freunde')
        ->assertSee('Alle Freunde (9)')
        ->assertSee('Alle Freunde')
        ->assertSee('Freund 9')
        ->assertDontSee('Freund 8');
});

it('the nav shows the number of waiting requests', function () {
    $anna = User::factory()->create();
    friendsTestService()->request(User::factory()->create(), $anna);
    friendsTestService()->request(User::factory()->create(), $anna);

    // Without the block markers Livewire adds once a component test ran in the same process.
    $html = preg_replace('/<!--.*?-->/s', '', $this->actingAs($anna)->get('/mitglieder')->assertOk()->getContent());

    expect($html)->toMatch('/>Konto\s*<span class="community-nav-count"[^>]*>2<span class="sr-only"> offene Freundschaftsanfragen/');

    $none = User::factory()->create();
    $this->actingAs($none)->get('/mitglieder')->assertDontSee('offene Freundschaftsanfragen');
});

it('removes the friendships of a deleted account and refreshes the others', function () {
    $anna = User::factory()->create();
    $ben = User::factory()->create();
    $cleo = User::factory()->create();
    friendsTestFriends($anna, $ben, 2);
    friendsTestService()->request($cleo, $anna);
    $ben->update(['character_points' => 500]);

    app(AnonymizeMember::class)->handle($anna);

    expect(Friendship::count())->toBe(0)
        ->and($ben->confirmedFriendsCount())->toBe(0)
        ->and($ben->fresh()->character_points)->toBe(0);
});

it('labels the five levels', function () {
    expect(collect(FriendLevel::cases())->map->label()->all())->toBe([
        'Freundschaft', 'Lockere Freundschaft', 'Gute Freundschaft', 'Enge Freundschaft', 'Tiefste Freundschaft',
    ])->and(FriendLevel::from(3)->color())->toBe('friends-level-3');
});
