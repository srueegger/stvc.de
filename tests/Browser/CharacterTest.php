<?php

use App\Models\Character;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;

function seriesWithCharacter(): array
{
    $series = Series::factory()->create();
    $character = Character::factory()->published()->create(['rank' => 'Captain', 'birth_place' => 'Mars']);
    $character->series()->attach($series);
    $character->addMedia(UploadedFile::fake()->image('cover.jpg', 800, 600))->toMediaCollection('cover');
    $character->addMedia(UploadedFile::fake()->image('galerie.jpg', 800, 450))->toMediaCollection('gallery');
    Character::factory()->published()->create()->series()->attach($series);

    return [$series, $character];
}

it('has an accessible character list', function () {
    [$series] = seriesWithCharacter();

    assertAccessible(ContentUrl::seriesCharacters($series));
});

it('has an accessible character page', function () {
    [$series, $character] = seriesWithCharacter();

    assertAccessible(ContentUrl::characterIn($character, $series));
});
