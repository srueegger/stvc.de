<?php

use App\Models\Character;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function characterIn(Series $series, array $attributes = [], bool $published = true): Character
{
    $factory = Character::factory();
    $character = ($published ? $factory->published() : $factory)->create($attributes);
    $character->series()->attach($series);

    return $character;
}

it('lists published characters in sort order', function () {
    $series = Series::factory()->create();
    characterIn($series, ['name' => 'Zeta', 'sort' => 1]);
    characterIn($series, ['name' => 'Beta', 'sort' => 2]);
    characterIn($series, ['name' => 'Alpha', 'sort' => 2]);
    characterIn($series, ['name' => 'Entwurf', 'sort' => 0], published: false);

    $this->get(ContentUrl::seriesCharacters($series))->assertOk()
        ->assertSeeInOrder(['Zeta', 'Alpha', 'Beta'])
        ->assertDontSee('Entwurf');
});

it('shows an empty state', function () {
    $series = Series::factory()->create();

    $this->get(ContentUrl::seriesCharacters($series))->assertOk()->assertSee('Noch keine Charaktere.');
    $this->get(ContentUrl::seriesCharacters(Series::factory()->create(['is_visible' => false])))->assertNotFound();
});

it('shows a character page', function () {
    $series = Series::factory()->create();
    $character = characterIn($series, [
        'name' => 'Jane Doe', 'actor_name' => 'Erika Muster', 'rank' => 'Captain',
        'birth_place' => 'Mars', 'biography_character' => '<p>Bio Figur</p>',
    ]);

    $this->get(ContentUrl::characterIn($character, $series))->assertOk()
        ->assertSee('<h1', false)->assertSee('Jane Doe')->assertSee('Erika Muster')
        ->assertSee('Captain')->assertSee('Mars')->assertSee('Bio Figur');
});

it('404s unpublished characters and foreign series', function () {
    $series = Series::factory()->create();
    $other = Series::factory()->create();
    $draft = characterIn($series, [], published: false);
    $foreign = characterIn($other);
    $hidden = characterIn(Series::factory()->create(['is_visible' => false]));

    $this->get(ContentUrl::characterIn($draft, $series))->assertNotFound();
    $this->get(ContentUrl::characterIn($foreign, $series))->assertNotFound();
    $this->get('/serien/'.$series->slug.'/charaktere/gibt-es-nicht')->assertNotFound();
    $this->get('/serien/'.$hidden->series->first()->slug.'/charaktere/'.$hidden->slug)->assertNotFound();
});

it('redirects to the canonical series', function () {
    $first = Series::factory()->create(['sort' => 1]);
    $second = Series::factory()->create(['sort' => 2]);
    $character = characterIn($second);
    $character->series()->attach($first);

    $this->get(ContentUrl::characterIn($character, $second))
        ->assertStatus(301)->assertRedirect(ContentUrl::characterIn($character, $first));
    $this->get(ContentUrl::characterIn($character, $first))->assertOk();
});

it('never redirects to a hidden series', function () {
    $hidden = Series::factory()->create(['sort' => 1, 'is_visible' => false]);
    $visible = Series::factory()->create(['sort' => 2]);
    $character = characterIn($visible);
    $character->series()->attach($hidden);

    expect(ContentUrl::canonicalCharacter($character))->toBe(ContentUrl::characterIn($character, $visible));
    $this->get(ContentUrl::characterIn($character, $visible))->assertOk();
    $this->get(ContentUrl::characterIn($character, $hidden))->assertNotFound();
});

it('links character names on the series page to the canonical url', function () {
    $first = Series::factory()->create(['sort' => 1]);
    $second = Series::factory()->create(['sort' => 2]);
    $character = characterIn($second, ['name' => 'Verlinkt']);
    $character->series()->attach($first);

    $this->get(ContentUrl::for($second))->assertOk()
        ->assertSee('href="'.ContentUrl::characterIn($character, $first).'"', false);
});

it('escapes plain text', function () {
    $series = Series::factory()->create();
    $character = characterIn($series, [
        'name' => xss(), 'actor_name' => xss(), 'rank' => xss(),
        'summary' => xss()."\nZweite Zeile", 'birth_place' => xss(),
    ]);

    assertEscaped($this->get(ContentUrl::seriesCharacters($series)));
    $response = $this->get(ContentUrl::characterIn($character, $series));
    assertEscaped($response);
    $response->assertSee(e(xss()).'<br />', false);
});

it('does not run n+1 queries', function () {
    $series = Series::factory()->create();
    characterIn($series);

    assertQueryCountStable(ContentUrl::seriesCharacters($series), function () use ($series) {
        foreach (range(1, 3) as $i) {
            characterIn($series)->series()->attach(Series::factory()->create());
        }
    });
});

it('does not run n+1 queries on the character page', function () {
    $series = Series::factory()->create();
    $character = characterIn($series);

    assertQueryCountStable(ContentUrl::characterIn($character, $series), function () use ($character) {
        $character->series()->attach(Series::factory()->count(3)->create());
    });
});

it('picks the canonical series without eager-loaded series', function () {
    $hidden = Series::factory()->create(['sort' => 0, 'is_visible' => false]);
    $second = Series::factory()->create(['sort' => 5]);
    $first = Series::factory()->create(['sort' => 1]);
    $character = characterIn($second);
    $character->series()->attach([$hidden->id, $first->id]);

    $fresh = Character::query()->findOrFail($character->id);
    expect($fresh->relationLoaded('series'))->toBeFalse()
        ->and(ContentUrl::canonicalCharacter($fresh))->toBe(ContentUrl::characterIn($fresh, $first));
});
