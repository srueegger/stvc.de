<?php

use App\Import\ImporterRegistry;
use App\Import\ImportReport;
use App\Members\AvatarFiles;
use App\Support\SiteCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Hält das Livewire-Skript beim Laden um $seconds zurück (ohne den Server zu blockieren), sodass Eingaben
 * nachweislich vor dem Livewire-Start geschehen. Wirkt für den Rest des Tests.
 */
function delayLivewireScript(float $seconds = 2.0): void
{
    app('router')->matched(function (RouteMatched $event) use ($seconds): void {
        if (str_ends_with($event->request->path(), '/livewire.js') || str_ends_with($event->request->path(), '/livewire.min.js')) {
            Amp\delay($seconds);
        }
    });
}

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

// Feature-Tests brauchen keinen Asset-Build; Browser-Tests laufen mit echtem Build.
// Avatar-Originale (private Disk, P13) landen nie im echten Speicher.
pest()->beforeEach(function () {
    $this->withoutVite();
    Storage::fake(AvatarFiles::DISK);
    Storage::fake(AvatarFiles::LEGACY_PRIVATE_DISK);
})->in('Feature');

/*
|--------------------------------------------------------------------------
| Site helpers
|--------------------------------------------------------------------------
*/

/**
 * Zaehlt die Abfragen eines GET auf $path, fuehrt $addMore() aus (legt weitere
 * Datensaetze an) und erwartet beim zweiten GET dieselbe Anzahl: keine N+1-Abfragen.
 */
function assertQueryCountStable(string $path, Closure $addMore): void
{
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $count = function () use ($path, &$queries): int {
        // Beide Messungen mit leerem Seiten-Cache, sonst zaehlt nur eine die gecachten Fragmente.
        SiteCache::flush();
        $queries = 0;
        test()->get($path)->assertOk();

        return $queries;
    };

    $before = $count();
    $addMore();
    $after = $count();

    expect($after)->toBe($before, "Abfragen auf {$path}: {$before} vorher, {$after} nach weiteren Datensaetzen.");
}

/**
 * Typischer XSS-Versuch fuer Escaping-Tests.
 */
function xss(): string
{
    return '<script>alert("x")</script>';
}

/**
 * Die Antwort enthaelt xss() nur escaped.
 */
function assertEscaped(TestResponse $response): void
{
    $response->assertSee(e(xss()), false)->assertDontSee(xss(), false);
}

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
