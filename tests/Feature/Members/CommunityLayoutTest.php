<?php

use App\Models\Page;
use App\Models\User;
use App\Support\SiteCache;
use App\View\PageMeta;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

it('offers guests login and registration in the header', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('data-test="user-menu-guest"', false)
        ->assertSee('href="/anmelden"', false)
        ->assertSee('href="/registrieren"', false)
        ->assertDontSee('Abmelden');
});

it('shows nickname, rank and profile link to a signed-in member', function () {
    $user = User::factory()->create(['name' => 'Captain Test', 'legacy_rank' => 'Commander']);

    $this->actingAs($user)->get('/')
        ->assertOk()
        ->assertSee('data-test="user-menu"', false)
        ->assertSeeText('Captain Test')
        ->assertSeeText('Commander')
        ->assertSee('href="/mitglieder/Captain%20Test"', false)
        ->assertSee('href="/konto"', false)
        ->assertSee('action="/abmelden"', false)
        ->assertDontSee('href="/anmelden"', false);
});

it('shows the rank Kadett while no legacy rank is set', function () {
    $this->actingAs(User::factory()->create(['name' => 'Neuling']))->get('/')
        ->assertSeeText('Kadett');
});

it('never puts the user menu into the cached page fragments', function () {
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Willkommen.</p>']);

    $this->actingAs(User::factory()->create(['name' => 'Erste Person']))->get('/')
        ->assertSeeText('Erste Person');

    // Cache ist jetzt warm; die zweite Person darf den Namen der ersten nie sehen.
    $this->app['auth']->forgetGuards();
    $this->actingAs(User::factory()->create(['name' => 'Zweite Person']))->get('/')
        ->assertSeeText('Zweite Person')
        ->assertDontSeeText('Erste Person');

    $this->app['auth']->forgetGuards();
    $this->get('/')->assertDontSeeText('Erste Person')->assertDontSeeText('Zweite Person');
});

it('links the community box of the home page to registration or the profile', function () {
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Willkommen.</p>']);

    $this->get('/')
        ->assertSee('data-test="community-register"', false)
        ->assertSee('data-test="community-login"', false)
        ->assertDontSee('data-test="community-profile"', false);

    $this->actingAs(User::factory()->create(['name' => 'Mitglied']))->get('/')
        ->assertSee('data-test="community-profile"', false)
        ->assertSee('Zu deinem Profil')
        ->assertDontSee('data-test="community-register"', false);
});

it('touches last_seen_at at most every five minutes without a second update', function () {
    $user = User::factory()->create();
    expect($user->last_seen_at)->toBeNull();

    $this->actingAs($user)->get('/')->assertOk();
    $first = $user->fresh()->last_seen_at;
    expect($first)->not->toBeNull();

    $updates = 0;
    DB::listen(function ($query) use (&$updates) {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, '`users`')) {
            $updates++;
        }
    });

    $this->travel(4)->minutes();
    $this->get('/')->assertOk();
    expect($updates)->toBe(0)
        ->and($user->fresh()->last_seen_at->equalTo($first))->toBeTrue();

    $this->travel(2)->minutes();
    $this->get('/')->assertOk();
    expect($updates)->toBe(1)
        ->and($user->fresh()->last_seen_at->greaterThan($first))->toBeTrue();
});

it('leaves updated_at and the page cache alone when touching last_seen_at', function () {
    $user = User::factory()->create();
    $this->get('/')->assertOk(); // legt die Inhaltsversion an
    $updatedAt = $user->updated_at;
    $version = Cache::get(SiteCache::VERSION_KEY);

    $this->travel(1)->hour();
    $this->actingAs($user)->get('/')->assertOk();

    expect($user->fresh()->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and(Cache::get(SiteCache::VERSION_KEY))->toBe($version);
});

it('shows status and success flash messages on every page', function (string $key) {
    $this->withSession([$key => 'Willkommen zurück! Test', '_flash' => ['old' => [$key], 'new' => []]])
        ->get('/')
        ->assertSee('data-test="flash-'.$key.'"', false)
        ->assertSeeText('Willkommen zurück! Test');

    $this->get('/')->assertDontSeeText('Willkommen zurück! Test');
})->with(['status', 'success']);

it('builds the community sub navigation from the configuration', function () {
    Route::get('/_community-layout-probe', fn () => Blade::render(
        '<x-layouts.community :meta="$meta"><p>Inhalt</p></x-layouts.community>',
        ['meta' => new PageMeta(title: 'Probe')],
    ));

    $this->get('/_community-layout-probe')
        ->assertOk()
        ->assertSee('aria-label="Community"', false)
        ->assertSee('href="/mitglieder"', false)
        ->assertDontSee('href="/konto" class="community-nav-link"', false)
        ->assertDontSeeText('Mein Profil');

    config(['stvc.community.nav' => [
        ['label' => 'Forum', 'url' => '/forum', 'auth' => false],
        ['label' => 'Nachrichten', 'url' => '/nachrichten', 'auth' => true],
    ]]);

    $this->get('/_community-layout-probe')->assertSeeText('Forum')->assertDontSeeText('Nachrichten');

    $user = User::factory()->create(['name' => 'Mitglied']);
    $this->actingAs($user)->get('/_community-layout-probe')->assertSeeText('Forum')->assertSeeText('Nachrichten');
});

it('lists profile and account in the sub navigation of a member', function () {
    Route::get('/_community-layout-probe', fn () => Blade::render(
        '<x-layouts.community :meta="$meta"><p>Inhalt</p></x-layouts.community>',
        ['meta' => new PageMeta(title: 'Probe')],
    ));

    $this->actingAs(User::factory()->create(['name' => 'Mitglied']))->get('/_community-layout-probe')
        ->assertSee('aria-label="Community"', false)
        ->assertSeeText('Mein Profil')
        ->assertSeeText('Konto')
        ->assertSee('href="/mitglieder/Mitglied"', false);
});
