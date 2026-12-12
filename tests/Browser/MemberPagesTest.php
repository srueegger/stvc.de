<?php

use App\Members\Visibility;
use App\Models\User;

beforeEach(function () {
    $member = User::factory()->create(['name' => 'Captain Test', 'legacy_rank' => 'Commander', 'last_seen_at' => now()]);
    $member->profile()->create([
        'hobbies' => 'Holodeck-Romane',
        'favorite_series' => 'Raumschiff Testprise',
        'homepage_url' => 'https://example.org/logbuch',
        'homepage_name' => 'Mein Logbuch',
        'motto' => 'Mutig voran.',
        'location' => 'Testhausen',
        'location_visibility' => Visibility::Public,
    ]);
    User::factory()->legacyUnclaimed()->create(['name' => 'Altkadett']);
    User::factory()->create(['name' => 'Späher Sieben']);
});

it('shows the member list accessibly in both themes', function () {
    assertAccessible('/mitglieder');
});

it('shows a profile accessibly in both themes', function () {
    assertAccessible('/mitglieder/'.rawurlencode('Captain Test'));
});

it('shows an unclaimed legacy profile accessibly in both themes', function () {
    assertAccessible('/mitglieder/Altkadett');
});

it('shows a profile to a signed-in member accessibly', function () {
    $this->actingAs(User::factory()->create(['name' => 'Spock']));

    assertAccessible('/mitglieder/'.rawurlencode('Captain Test'));
});

it('filters and opens a profile from the member list', function () {
    visit('/mitglieder')
        ->fill('#member-search', 'capt')
        ->press('Anzeigen')
        ->assertSee('Captain Test')
        ->assertDontSee('Altkadett')
        ->click('Captain Test')
        ->assertPathIs('/mitglieder/Captain%20Test')
        ->assertSee('Mutig voran.')
        ->assertNoJavaScriptErrors();
});

it('works on 375 px without horizontal overflow', function (string $path) {
    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['/mitglieder', '/mitglieder/Captain%20Test']);
