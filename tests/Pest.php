<?php

use App\Import\ImporterRegistry;
use App\Import\ImportReport;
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
    ->in('Feature', 'Browser');

/*
|--------------------------------------------------------------------------
| Browser helpers
|--------------------------------------------------------------------------
*/

/**
 * Besucht $path je einmal im hellen und im dunklen Farbschema und prueft, dass
 * keine JavaScript-Fehler und keine kritischen oder schwerwiegenden
 * Barrierefreiheitsprobleme (axe, inkl. Farbkontrast) auftreten.
 */
function assertAccessible(string $path): void
{
    visit($path)->inLightMode()
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->inDarkMode()
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
}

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

/**
 * Runs only the given importers in registry order, without the follow-ups the command
 * adds to body-owning types (media, redirects), and writes the report to $path.
 *
 * @param  list<string>  $keys
 * @return array<string, mixed> decoded report
 */
function runImportersOnly(array $keys, string $path): array
{
    $map = app(ImporterRegistry::class)->map();
    $report = new ImportReport;

    foreach (array_keys($map) as $key) {
        if (in_array($key, $keys, true)) {
            app($map[$key])->execute($report);
        }
    }

    @mkdir(dirname($path), 0777, true);
    $report->writeTo($path);

    return json_decode(file_get_contents($path), true);
}
