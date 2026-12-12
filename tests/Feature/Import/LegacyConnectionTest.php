<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

it('creates the legacy tables empty on the legacy connection', function () {
    $this->loadLegacySchema();

    expect(DB::connection('legacy')->table('episoden')->count())->toBe(0)
        ->and(DB::connection('legacy')->table('struktur_17')->count())->toBe(0);
});

it('stores string values url-encoded like the old cms', function () {
    $this->loadLegacySchema();

    $id = $this->legacyRow('serien', ['titel' => 'Raumschiff Voyager']);

    expect(DB::connection('legacy')->table('serien')->where('id', $id)->value('titel'))
        ->toBe('Raumschiff%20Voyager');
});

it('encodes umlauts and the euro sign as windows-1252 and allows raw values', function () {
    $this->loadLegacySchema();

    $a = $this->legacyRow('serien', ['titel' => 'Für 99€']);
    $b = $this->legacyRow('serien', ['titel' => 'raw:F%26uuml%3Br']);

    $table = DB::connection('legacy')->table('serien');
    expect($table->where('id', $a)->value('titel'))->toBe('F%FCr%2099%80')
        ->and(DB::connection('legacy')->table('serien')->where('id', $b)->value('titel'))->toBe('F%26uuml%3Br');
});

it('starts every test with empty legacy tables', function () {
    $this->loadLegacySchema();
    $this->legacyRow('serien', ['titel' => 'Voyager']);
    expect(DB::connection('legacy')->table('serien')->count())->toBe(1);

    $this->loadLegacySchema();

    expect(DB::connection('legacy')->table('serien')->count())->toBe(0);
});

it('refuses to truncate when legacy does not point at the test database', function () {
    $this->loadLegacySchema();
    $this->legacyRow('serien', ['titel' => 'Voyager']);

    config(['database.connections.legacy.database' => 'legacy_stvcwebsite']);

    expect(fn () => $this->loadLegacySchema())->toThrow(RuntimeException::class, 'legacy_stvcwebsite');

    config(['database.connections.legacy.database' => config('database.connections.mariadb.database')]);
    DB::purge('legacy');
    expect(DB::connection('legacy')->table('serien')->count())->toBe(1);
});

it('refuses to truncate when legacy_community does not point at the test database', function () {
    $this->loadLegacySchema();
    $this->legacyCommunityRow('users', ['nickname' => 'raw:Testnick']);

    config(['database.connections.legacy_community.database' => 'legacy_stvc']);

    expect(fn () => $this->loadLegacySchema())->toThrow(RuntimeException::class, 'legacy_stvc');

    config(['database.connections.legacy_community.database' => config('database.connections.mariadb.database')]);
    DB::purge('legacy_community');
    expect(DB::connection('legacy_community')->table('users')->count())->toBe(1);
});

it('refuses to work when legacy_community has no test prefix', function () {
    config(['database.connections.legacy_community.prefix' => '']);

    expect(fn () => $this->loadLegacySchema())->toThrow(RuntimeException::class, 'Praefix')
        ->and(fn () => $this->legacyCommunityRow('users', ['nickname' => 'raw:Testnick']))->toThrow(RuntimeException::class);

    config(['database.connections.legacy_community.prefix' => 'legacy_stvc_']);
});

it('keeps the community tables apart from the own users table', function () {
    $this->loadLegacySchema();
    $this->legacyCommunityRow('users', ['nickname' => 'raw:Testnick']);

    expect(DB::connection('legacy_community')->table('users')->count())->toBe(1)
        ->and(DB::table('users')->count())->toBe(0);
});

it('has the lookup tables bereiche and newsquellen', function () {
    $this->loadLegacySchema();

    expect(DB::connection('legacy')->table('bereiche')->count())->toBe(0)
        ->and(DB::connection('legacy')->table('newsquellen')->count())->toBe(0);
});

it('maps legacy series to universes', function () {
    expect(config('stvc-import.series.6.universe'))->toBe('weitere-sci-fi')
        ->and(config('stvc-import.series.7.type'))->toBe('film_series')
        ->and(config('stvc-import.rubric_series.54'))->toBe(4)
        ->and(config('stvc-import.news_subdivisions.5.type'))->toBe('focus')
        ->and(config('stvc-import.archive_sections'))->toHaveKey('technikcenter')
        ->and(config('stvc.legacy'))->toHaveKey('public_html');
});
