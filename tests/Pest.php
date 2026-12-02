<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Import helpers
|--------------------------------------------------------------------------
*/

/**
 * Fuehrt stvc:import fuer die angegebenen Typen aus (leer = alle).
 */
function runImport(string ...$keys): PendingCommand
{
    return test()->artisan('stvc:import', ['types' => $keys]);
}
