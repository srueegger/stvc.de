<?php

use App\Enums\Market;
use App\Models\Character;
use App\Models\Episode;
use App\Models\EpisodeViewership;
use App\Models\Series;

it('stores DE and US viewership per episode', function () {
    $episode = Episode::factory()->create();
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::DE, 'viewers' => 3_200_000, 'share' => 12.5]);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::US, 'viewers' => 6_100_000, 'rating' => 4.2]);

    $de = $episode->viewerships()->where('market', Market::DE)->first();
    $us = $episode->viewerships()->where('market', Market::US)->first();

    expect($de->viewers)->toBe(3_200_000)
        ->and($de->market)->toBe(Market::DE)
        ->and($us->viewers)->toBe(6_100_000)
        ->and($episode->viewerships)->toHaveCount(2);
});

it('allows several entries of the same market for one episode (reruns)', function () {
    $episode = Episode::factory()->create();
    EpisodeViewership::factory()->count(2)->for($episode)->create(['market' => Market::DE]);

    expect($episode->viewerships()->where('market', Market::DE)->count())->toBe(2);
});

it('allows nullable viewership figures', function () {
    $v = EpisodeViewership::factory()->create([
        'market' => Market::US, 'aired_on' => null, 'viewers' => null, 'share' => null, 'note' => null,
    ]);

    expect($v->fresh()->viewers)->toBeNull();
});

it('removes viewerships when the episode is deleted', function () {
    $v = EpisodeViewership::factory()->create();
    $v->episode->delete();

    expect(EpisodeViewership::count())->toBe(0);
});

it('lets a character belong to several series', function () {
    [$voy, $tng] = Series::factory()->count(2)->create();
    $char = Character::factory()->create();
    $char->series()->attach([$voy->id, $tng->id]);

    expect($char->series()->count())->toBe(2)
        ->and($voy->characters()->count())->toBe(1);
});

it('generates globally unique character slugs', function () {
    $a = Character::factory()->create(['name' => 'Seven of Nine']);
    $b = Character::factory()->create(['name' => 'Seven of Nine']);

    expect([$a->slug, $b->slug])->toBe(['seven-of-nine', 'seven-of-nine-2']);
});

it('keeps character birth date as free text and actor birth date as date', function () {
    $c = Character::factory()->create(['birth_date_text' => '2335', 'actor_birth_date' => '1960-03-05']);

    expect($c->fresh()->birth_date_text)->toBe('2335')
        ->and($c->fresh()->actor_birth_date->toDateString())->toBe('1960-03-05');
});
