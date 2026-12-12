<?php

use App\Models\Article;

it('is accessible with results, without results and without a term', function () {
    Article::factory()->published()->create(['title' => 'Borg-Artikel', 'lead' => 'Neues zu den Borg.']);

    assertAccessible('/suche?q=Borg');
    assertAccessible('/suche?q=Romulaner');
    assertAccessible('/suche');
});

it('shows results while typing without a reload', function () {
    Article::factory()->published()->create(['title' => 'Borg-Artikel', 'lead' => 'Neues zu den Borg.']);
    Article::factory()->published()->create(['title' => 'Andere Meldung']);

    visit('/suche')
        ->type('#search-page-input', 'Borg')
        ->waitForText('Borg-Artikel')
        ->assertDontSee('Andere Meldung')
        ->assertQueryStringHas('q', 'Borg')
        ->assertNoJavaScriptErrors();
});

it('leads from the header search form to the results', function () {
    Article::factory()->published()->create(['title' => 'Borg-Artikel']);

    visit('/')
        ->type('#site-search', 'Borg')
        ->press('Suchen')
        ->waitForText('Borg-Artikel')
        ->assertQueryStringHas('q', 'Borg')
        ->assertNoJavaScriptErrors();
});
