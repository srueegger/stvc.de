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
