<?php

use App\Community\Friends\Friendships;
use App\Models\Friendship;
use App\Models\User;

/** @return array{me: User, ben: User, cleo: User, dora: User} a member with one friend, one open request and one asked member */
function friendsBrowserTestFixture(): array
{
    $me = User::factory()->create(['name' => 'Ich Selbst']);
    $ben = User::factory()->create(['name' => 'Ben Freund']);
    $cleo = User::factory()->create(['name' => 'Cleo Anfrage']);
    $dora = User::factory()->create(['name' => 'Dora Neu']);

    Friendship::factory()->between($me, $ben)->level(3)->create();
    app(Friendships::class)->request($cleo, $me);

    return compact('me', 'ben', 'cleo', 'dora');
}

it('shows the friends list accessibly in both themes', function () {
    ['me' => $me] = friendsBrowserTestFixture();
    foreach (range(1, 5) as $level) {
        Friendship::factory()->between($me, User::factory()->create(['name' => "Pilot {$level}"]))->level($level)->create();
    }

    assertAccessible('/mitglieder/Ich%20Selbst/freunde');
});

it('shows a profile with the friend button accessibly in both themes', function () {
    ['me' => $me, 'ben' => $ben] = friendsBrowserTestFixture();
    $this->actingAs($me);

    assertAccessible($ben->profileUrl());
});

it('shows the own requests page accessibly in both themes', function () {
    ['me' => $me, 'dora' => $dora] = friendsBrowserTestFixture();
    app(Friendships::class)->request($me, $dora);
    $this->actingAs($me);

    assertAccessible('/konto/freunde');
});

it('works on 375 px without horizontal overflow', function (string $path) {
    ['me' => $me] = friendsBrowserTestFixture();
    $this->actingAs($me);

    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['/mitglieder/Ich%20Selbst/freunde', '/mitglieder/Ben%20Freund', '/konto/freunde']);

it('asks for a friendship and accepts it on the requests page', function () {
    ['me' => $me, 'cleo' => $cleo, 'dora' => $dora] = friendsBrowserTestFixture();
    $this->actingAs($me);

    // Ask on the profile of Dora.
    visit($dora->profileUrl())->on()->mobile()
        ->assertSee('Freundschaft anfragen')
        ->click('@friendship-request')
        ->waitForText('Anfrage gestellt')
        ->assertSee('Anfrage zurücknehmen')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    expect(app(Friendships::class)->between($me, $dora)->pending_by_id)->toBe($me->id);

    // Accept the request of Cleo.
    visit('/konto/freunde')->on()->mobile()
        ->assertSee('Cleo Anfrage')
        ->assertSee('Dora Neu')
        ->click('@friend-accept')
        ->waitForText('Die Anfrage ist angenommen.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    expect(app(Friendships::class)->between($me, $cleo)->level)->toBe(1)
        ->and($me->confirmedFriendsCount())->toBe(2);
});

it('ends a friendship only after confirmation', function () {
    ['me' => $me, 'ben' => $ben] = friendsBrowserTestFixture();
    $this->actingAs($me);

    visit($ben->profileUrl())->on()->mobile()
        ->assertSee('Gute Freundschaft')
        ->click('@friendship-end')
        ->waitForText('wirklich beenden?')
        ->assertNoAccessibilityIssues()
        ->click('@friendship-end-no')
        ->assertDontSee('wirklich beenden?')
        ->click('@friendship-end')
        ->click('@friendship-end-yes')
        ->waitForText('Freundschaft anfragen')
        ->assertNoJavaScriptErrors();

    expect(app(Friendships::class)->between($me, $ben))->toBeNull();
});
