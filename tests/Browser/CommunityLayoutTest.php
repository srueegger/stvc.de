<?php

use App\Models\Page;
use App\Models\User;

beforeEach(function () {
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Willkommen in der Community.</p>']);
});

it('is accessible as guest', function () {
    assertAccessible('/');
});

it('is accessible when signed in, with the menu closed', function () {
    $this->actingAs(User::factory()->create(['name' => 'Captain Test', 'legacy_rank' => 'Commander']));

    assertAccessible('/');
});

it('opens the user menu accessibly in both themes', function (string $mode) {
    $this->actingAs(User::factory()->create(['name' => 'Captain Test', 'legacy_rank' => 'Commander']));

    $page = visit('/');
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->assertSeeIn('[data-test="user-menu"]', 'Captain Test')
        ->assertSeeIn('[data-test="user-menu"]', 'Commander')
        ->click('[data-test="user-menu"] summary')
        ->assertVisible('[data-test="user-menu-profile"]')
        ->assertVisible('[data-test="user-menu-logout"]')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('shows the guest links in both themes accessibly', function (string $mode) {
    $page = visit('/');
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->assertVisible('.site-topbar [data-test="user-menu-guest"]')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('puts the user menu into the mobile menu at 375 px', function () {
    $this->actingAs(User::factory()->create(['name' => 'Captain Test', 'legacy_rank' => 'Commander']));

    visit('/')->on()->mobile()
        ->assertMissing('[data-test="user-menu"]')
        ->click('[aria-controls="site-menu"]')
        ->assertVisible('[data-test="user-menu-mobile"]')
        ->assertSeeIn('[data-test="user-menu-mobile"]', 'Captain Test')
        ->assertSeeIn('[data-test="user-menu-mobile"]', 'Abmelden')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
});

it('puts the guest links into the mobile menu at 375 px', function () {
    visit('/')->on()->mobile()
        ->click('[aria-controls="site-menu"]')
        ->assertVisible('#site-menu [data-test="user-menu-guest"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
});

it('logs out through the menu', function () {
    $this->actingAs(User::factory()->create(['name' => 'Captain Test']));

    visit('/')
        ->click('[data-test="user-menu"] summary')
        ->click('[data-test="user-menu-logout"]')
        ->assertPathIs('/')
        ->assertPresent('.site-topbar [data-test="user-menu-guest"]')
        ->assertNoJavaScriptErrors();
});
