<?php

use App\Models\Universe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('generates a slug on creating and suffixes collisions', function () {
    $a = Universe::factory()->create(['name' => 'Star Trek']);
    $b = Universe::factory()->create(['name' => 'Star Trek']);
    $c = Universe::factory()->create(['name' => 'Star Trek']);

    expect([$a->slug, $b->slug, $c->slug])->toBe(['star-trek', 'star-trek-2', 'star-trek-3']);
});

it('keeps an explicitly given slug', function () {
    expect(Universe::factory()->create(['name' => 'X', 'slug' => 'custom'])->slug)->toBe('custom');
});

it('truncates long slug bases to 200 characters and stays unique', function () {
    $title = str_repeat('Sehr langer Titel ', 20);
    expect(strlen($title))->toBeGreaterThan(300);

    $first = (new Universe(['name' => $title]))->generateUniqueSlug();
    expect(strlen($first))->toBeLessThanOrEqual(200)->and($first)->not->toEndWith('-');

    Universe::factory()->create(['name' => 'Lang', 'slug' => $first]);

    $second = (new Universe(['name' => $title]))->generateUniqueSlug();
    expect($second)->toBe($first.'-2')->and(strlen($second))->toBeLessThanOrEqual(202);
});
