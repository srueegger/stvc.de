<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $user = User::factory()->claimed()->create(['name' => 'Captain Test', 'email' => 'captain@example.test']);
    $user->assignRole(Role::findOrCreate('mitglied', 'web'));
    $user->profile()->create(['hobbies' => 'Holodeck-Romane']);

    $this->actingAs($user);
});

it('shows the account pages accessibly in both themes', function (string $path) {
    assertAccessible($path);
})->with(['/konto', '/konto/profil', '/konto/einstellungen']);

it('works on 375 px without horizontal overflow', function (string $path) {
    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['/konto', '/konto/profil', '/konto/einstellungen']);

it('saves the profile with the form and shows errors accessibly', function () {
    visit('/konto/profil')
        ->inDarkMode()
        ->type('#profile-homepage_url', 'javascript:alert(1)')
        ->click('@profile-submit')
        ->waitForText('http:// oder https://')
        ->assertNoAccessibilityIssues()
        ->clear('#profile-homepage_url')
        ->type('#profile-homepage_url', 'https://example.org')
        ->type('#profile-location', 'Testhausen')
        ->select('#profile-location_visibility', 'public')
        ->click('@profile-submit')
        ->waitForText('Dein Profil ist gespeichert.')
        ->assertNoJavaScriptErrors();

    expect(User::where('name', 'Captain Test')->first()->profile->location)->toBe('Testhausen');
});

it('keeps the stored select values on load and after saving', function () {
    $profile = User::where('name', 'Captain Test')->first()->profile;
    $profile->update(['birthday_display' => 'full', 'birthday_visibility' => 'public', 'location_visibility' => 'members']);

    $page = visit('/konto/profil')
        ->assertValue('#profile-birthday_display', 'full')
        ->assertValue('#profile-birthday_visibility', 'public')
        ->assertValue('#profile-location_visibility', 'members');

    $page->type('#profile-location', 'Testhausen')
        ->click('@profile-submit')
        ->waitForText('Dein Profil ist gespeichert.')
        ->assertValue('#profile-birthday_display', 'full')
        ->assertNoJavaScriptErrors();

    $profile->refresh();
    expect($profile->birthday_display->value)->toBe('full')
        ->and($profile->birthday_visibility->value)->toBe('public')
        ->and($profile->location_visibility->value)->toBe('members');
});

it('deletes the account with nickname and password', function () {
    visit('/konto/einstellungen')
        ->type('#settings-delete-nickname', 'Captain')
        ->type('#settings-delete-password', 'password')
        ->click('@delete-submit')
        ->waitForText('Der Nickname stimmt nicht')
        ->assertNoAccessibilityIssues()
        ->clear('#settings-delete-nickname')
        ->type('#settings-delete-nickname', 'Captain Test')
        ->click('@delete-submit')
        ->waitForText('Dein Konto ist gelöscht')
        ->assertPathIs('/')
        ->assertSee('Anmelden')
        ->assertNoJavaScriptErrors();

    expect(User::query()->whereNotNull('anonymized_at')->count())->toBe(1);
});
