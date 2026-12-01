<?php

use Illuminate\Support\Facades\DB;

it('uses utf8mb4 for the database', function () {
    $row = DB::selectOne('SELECT @@character_set_database AS cs, @@collation_database AS co');

    expect($row->cs)->toBe('utf8mb4')
        ->and($row->co)->toBe('utf8mb4_unicode_ci');
});

it('runs in german locale and berlin timezone', function () {
    expect(app()->getLocale())->toBe('de')
        ->and(config('app.timezone'))->toBe('Europe/Berlin');
});
