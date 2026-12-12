<?php

use App\View\PageMeta;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

it('is accessible in both themes', fn () => assertAccessible('/serien/gibt-es-nicht'));

it('gives every search landmark of the 404 page a unique name', function (string $mode) {
    $page = visit('/serien/gibt-es-nicht');
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    // Stufe 2 schliesst "moderate" ein, z. B. axe landmark-unique.
    $page->assertNoAccessibilityIssues(2);
})->with(['light', 'dark']);

it('loads no third-party resources', function () {
    $resources = visit('/serien/gibt-es-nicht')->script(<<<'JS'
        (() => {
            const entries = performance.getEntriesByType('resource');
            return {
                count: entries.length,
                foreign: entries.filter(e => new URL(e.name).origin !== location.origin).map(e => e.name),
            };
        })()
        JS);

    // Mindestens CSS, JS und Schriften wurden geladen – sonst prüft der Test nichts.
    expect($resources['count'])->toBeGreaterThan(0)
        ->and($resources['foreign'])->toBe([]);
});

it('remembers the chosen theme', function () {
    visit('/serien/gibt-es-nicht')->inDarkMode()
        ->assertAttribute('@theme-toggle', 'aria-label', 'Zum hellen Modus wechseln')
        ->click('@theme-toggle')
        ->assertAttribute(':root', 'data-theme', 'light')
        ->assertAttribute('@theme-toggle', 'aria-label', 'Zum dunklen Modus wechseln')
        ->assertSeeIn('@theme-toggle', 'Dunkel')
        ->navigate('/serien/gibt-es-nicht')
        ->assertAttribute(':root', 'data-theme', 'light')
        ->assertScript('getComputedStyle(document.body).backgroundColor', 'rgb(233, 237, 241)');
});

it('opens the mobile menu', function () {
    visit('/serien/gibt-es-nicht')->on()->mobile()
        ->assertMissing('#site-menu')
        ->assertAttribute('[aria-controls="site-menu"]', 'aria-expanded', 'false')
        ->click('Menü')
        ->assertVisible('#site-menu')
        ->assertAttribute('[aria-controls="site-menu"]', 'aria-expanded', 'true')
        ->assertVisible('#site-search');
});

it('shows the navigation without the menu button on wide screens', function () {
    visit('/serien/gibt-es-nicht')->on()->desktop()
        ->assertVisible('#site-menu')
        ->assertMissing('[aria-controls="site-menu"]');
});

it('shows a visible focus ring on the skip link', function (string $mode) {
    $page = visit('/serien/gibt-es-nicht');
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->keys('html > body', 'Tab')
        ->assertScript('document.activeElement.dataset.test', 'skip-link')
        ->assertVisible('@skip-link')
        ->assertScript("getComputedStyle(document.activeElement).outlineStyle !== 'none'")
        ->assertScript('parseFloat(getComputedStyle(document.activeElement).outlineWidth) >= 2');
})->with(['light', 'dark']);

it('does not scroll horizontally with a very long word at 375 px', function () {
    $word = str_repeat('Donaudampfschifffahrtsgesellschaftskapitän', 3);
    Route::get('/_langes-wort', fn () => Blade::render(
        '<x-layouts.site :meta="$meta"><h1>{{ $word }}</h1><x-rich-text :html="$body" /></x-layouts.site>',
        ['meta' => new PageMeta($word), 'word' => $word, 'body' => "<p>{$word}</p>"],
    ));

    visit('/_langes-wort')->on()->mobile()
        ->assertSee('Donaudampf')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});
