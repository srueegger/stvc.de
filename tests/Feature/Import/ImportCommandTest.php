<?php

use App\Import\ImporterRegistry;
use App\Import\Importers\Importer;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Import\UpsertResult;
use App\Import\UpsertStatus;
use App\Models\Author;
use App\Models\Character;
use App\Models\Comment;
use App\Models\LegacyId;
use Illuminate\Support\Facades\Artisan;

/**
 * Registers a test importer that upserts the given names as authors.
 *
 * @param  list<string>  $names
 */
function registerAuthorImporter(array $names, ?string $failOn = null): void
{
    $importer = new class($names, $failOn) extends Importer
    {
        /** @param list<string> $names */
        public function __construct(private array $names, private ?string $failOn) {}

        public function key(): string
        {
            return 'authors';
        }

        public function run(ImportReport $report): void
        {
            foreach ($this->names as $i => $name) {
                $this->upsertByLegacy(Author::class, 'test', $i + 1, function (Author $author) use ($name) {
                    if ($name === $this->failOn) {
                        throw new RuntimeException('kaputt');
                    }
                    $author->fill(['name' => $name]);
                });
            }
        }
    };

    $registry = new ImporterRegistry;
    $registry->register('authors', $importer::class);
    app()->instance(ImporterRegistry::class, $registry);
    app()->instance($importer::class, $importer);
}

it('imports idempotently and reports unchanged on the second run', function () {
    registerAuthorImporter(['Anna', 'Bert']);
    $path = storage_path('framework/testing/report-idem.json');
    @mkdir(dirname($path), 0777, true);

    runImport('authors')->assertSuccessful();
    expect(Author::count())->toBe(2);

    test()->artisan('stvc:import', ['types' => ['authors'], '--report' => $path])->assertSuccessful();
    expect(Author::count())->toBe(2);

    $data = json_decode(file_get_contents($path), true);
    expect($data['counts']['authors']['skipped'])->toBe(2)
        ->and($data['counts']['authors']['created'])->toBe(0)
        ->and($data['counts']['authors']['updated'])->toBe(0);
    @unlink($path);
});

it('reports a failing record as error and continues', function () {
    registerAuthorImporter(['Anna', 'Kaputt', 'Cora'], failOn: 'Kaputt');
    $path = storage_path('framework/testing/report-err.json');
    @mkdir(dirname($path), 0777, true);

    test()->artisan('stvc:import', ['types' => ['authors'], '--report' => $path])->assertSuccessful();

    expect(Author::pluck('name')->all())->toBe(['Anna', 'Cora']);
    $data = json_decode(file_get_contents($path), true);
    expect($data['counts']['authors']['errors'])->toBe(1)
        ->and($data['counts']['authors']['created'])->toBe(2)
        ->and($data['errors'][0]['legacy_ref'])->toBe('2');
    @unlink($path);
});

it('fails on an unknown type key', function () {
    runImport('nope')->assertFailed();
});

it('fails on a known but not yet implemented key', function () {
    // A registry without any implemented importer: independent of which keys exist today.
    app()->instance(ImporterRegistry::class, new class extends ImporterRegistry
    {
        public function map(): array
        {
            return [];
        }
    });

    runImport('reviews')->assertFailed();
});

it('writes counts to the report file', function () {
    registerAuthorImporter(['Anna']);
    $path = storage_path('framework/testing/report-counts.json');
    @mkdir(dirname($path), 0777, true);

    test()->artisan('stvc:import', ['types' => ['authors'], '--report' => $path])->assertSuccessful();

    $data = json_decode(file_get_contents($path), true);
    expect($data)->toHaveKey('counts')
        ->and($data['counts']['authors']['created'])->toBe(1);
    @unlink($path);
});

it('does not restore soft-deleted records on re-import', function () {
    $author = Author::factory()->create();
    $importer = new class extends Importer
    {
        public ?int $commentableId = null;

        public function key(): string
        {
            return 'comments';
        }

        public function run(ImportReport $report): void
        {
            $this->upsertByLegacy(Comment::class, 'test', 1, function (Comment $c) {
                $c->fill([
                    'commentable_type' => (new Author)->getMorphClass(),
                    'commentable_id' => $this->commentableId,
                    'body' => 'Hallo',
                ]);
            });
        }
    };
    $importer->commentableId = $author->id;
    $registry = new ImporterRegistry;
    $registry->register('comments', $importer::class);
    app()->instance(ImporterRegistry::class, $registry);
    app()->instance($importer::class, $importer);

    runImport('comments')->assertSuccessful();
    $comment = Comment::query()->firstOrFail();
    $comment->delete();

    runImport('comments')->assertSuccessful();

    expect(Comment::withTrashed()->count())->toBe(1)
        ->and(Comment::withTrashed()->find($comment->id)->trashed())->toBeTrue();
});

class ClosureImporterBase extends Importer
{
    public function __construct(private string $k, private Closure $closure, private array $searchable) {}

    public function key(): string
    {
        return $this->k;
    }

    public function run(ImportReport $report): void
    {
        ($this->closure)->call($this, $report);
    }

    public function searchableModels(): array
    {
        return $this->searchable;
    }

    public function up(string $class, int $id, callable $fill, ?callable $after = null): UpsertResult
    {
        return $this->upsertByLegacy($class, 'test', $id, $fill, $after);
    }
}

/**
 * Registers an importer whose run() is the given closure (bound to the importer).
 *
 * @param  list<class-string>  $searchable
 */
function registerImporter(string $key, Closure $run, array $searchable = []): Importer
{
    static $n = 0;
    $class = 'ClosureImporter'.(++$n);
    eval("class {$class} extends ClosureImporterBase {}");
    $importer = new $class($key, $run, $searchable);

    $registry = app(ImporterRegistry::class);
    $registry->register($key, $class);
    app()->instance(ImporterRegistry::class, $registry);
    app()->instance($class, $importer);

    return $importer;
}

function reportData(string $path): array
{
    return json_decode(file_get_contents($path), true);
}

function importWithReport(array $types, string $path, array $options = [])
{
    @mkdir(dirname($path), 0777, true);

    return test()->artisan('stvc:import', ['types' => $types, '--report' => $path] + $options);
}

it('reports created, then updated on changed data', function () {
    $name = 'Anna';
    $statuses = [];
    registerImporter('authors', function () use (&$name, &$statuses) {
        $statuses[] = $this->up(Author::class, 1, fn (Author $a) => $a->fill(['name' => $name]))->status;
    });
    $path = storage_path('framework/testing/r1.json');

    importWithReport(['authors'], $path)->assertSuccessful();
    expect(reportData($path)['counts']['authors']['created'])->toBe(1);

    $name = 'Anna Neu';
    importWithReport(['authors'], $path)->assertSuccessful();
    expect(reportData($path)['counts']['authors']['updated'])->toBe(1)
        ->and($statuses)->toBe([UpsertStatus::Created, UpsertStatus::Updated]);
});

it('counts an unchanged record as updated when after returns true', function () {
    $result = [];
    registerImporter('authors', function () use (&$result) {
        $result[] = $this->up(Author::class, 1, fn (Author $a) => $a->fill(['name' => 'Anna']), fn () => true)->status;
    });

    runImport('authors')->assertSuccessful();
    runImport('authors')->assertSuccessful();

    expect($result)->toBe([UpsertStatus::Created, UpsertStatus::Updated]);
});

it('skips with the reason of a SkipRecord and rolls back', function () {
    registerImporter('authors', function () {
        $this->up(Author::class, 1, function (Author $a) {
            $a->fill(['name' => 'Anna']);
            throw new SkipRecord('kein Name');
        });
    });
    $path = storage_path('framework/testing/r2.json');

    importWithReport(['authors'], $path)->assertSuccessful();

    $data = reportData($path);
    expect(Author::count())->toBe(0)
        ->and($data['counts']['authors']['skipped'])->toBe(1)
        ->and($data['counts']['authors']['errors'])->toBe(0)
        ->and($data['skip_reasons'][0]['reason'])->toBe('kein Name');
});

it('returns Deleted for soft-deleted hits without calling fill or after', function () {
    $author = Author::factory()->create();
    $comment = Comment::factory()->create(['commentable_type' => $author->getMorphClass(), 'commentable_id' => $author->id]);
    $comment->assignLegacyId('test', 1);
    $comment->delete();
    $calls = 0;
    $status = null;
    registerImporter('comments', function () use (&$calls, &$status) {
        $status = $this->up(Comment::class, 1, function () use (&$calls) {
            $calls++;
        }, function () use (&$calls) {
            $calls++;

            return true;
        })->status;
    });

    runImport('comments')->assertSuccessful();

    expect($status)->toBe(UpsertStatus::Deleted)->and($calls)->toBe(0);
});

it('rolls back save and legacy id when after throws', function () {
    $status = null;
    registerImporter('authors', function () use (&$status) {
        $status = $this->up(Author::class, 1, fn (Author $a) => $a->fill(['name' => 'Anna']), function () {
            throw new RuntimeException('nachher kaputt');
        })->status;
    });
    $path = storage_path('framework/testing/r3.json');

    importWithReport(['authors'], $path)->assertSuccessful();

    expect($status)->toBe(UpsertStatus::Failed)
        ->and(Author::count())->toBe(0)
        ->and(LegacyId::count())->toBe(0)
        ->and(reportData($path)['errors'][0]['message'])->toContain('nachher kaputt')->toContain('.php:');
});

it('runs only requested keys in registry order', function () {
    $order = [];
    registerImporter('series', function () use (&$order) {
        $order[] = 'series';
    });
    registerImporter('authors', function () use (&$order) {
        $order[] = 'authors';
    });
    registerImporter('episodes', function () use (&$order) {
        $order[] = 'episodes';
    });

    runImport('series', 'authors')->assertSuccessful();

    expect($order)->toBe(['authors', 'series']);
});

it('writes the report and fails when the run aborts', function () {
    registerImporter('authors', function () {
        $this->up(Author::class, 1, fn (Author $a) => $a->fill(['name' => 'Anna']));
        throw new RuntimeException('Verbindung weg');
    });
    $path = storage_path('framework/testing/r4.json');
    @unlink($path);

    importWithReport(['authors'], $path)->assertFailed();

    expect(reportData($path)['counts']['authors']['created'])->toBe(1);
});

it('reindexes only touched searchable models and honours --no-reindex', function () {
    $calls = [];
    Artisan::command('scout:import {model}', function (string $model) use (&$calls) {
        $calls[] = $model;
    });
    registerImporter('authors', function () {}, [Character::class]);

    runImport('authors')->assertSuccessful();
    expect($calls)->toBe([Character::class]);

    $calls = [];
    test()->artisan('stvc:import', ['types' => ['authors'], '--no-reindex' => true])->assertSuccessful();
    expect($calls)->toBe([]);
});

it('rejects registering unknown keys', function () {
    (new ImporterRegistry)->register('bogus', stdClass::class);
})->throws(InvalidArgumentException::class);

// Probelauf (Task 12): ~460 gleichartige Quotenwarnungen verdeckten die uebrigen Warnungen.
it('groups repetitive warnings in the summary and keeps every entry in the report', function () {
    $importer = new class extends Importer
    {
        public function key(): string
        {
            return 'viewerships';
        }

        public function run(ImportReport $report): void
        {
            foreach ([12.5, 99.99, 140, 7, 1000] as $i => $value) {
                $report->warn($this->key(), "struktur_8:{$i}", "marktanteil auf {$value} abgeschnitten, ohne Wert importiert");
            }
            $report->warn($this->key(), 'a', 'Datei fehlt: media/a_1.jpg');
            $report->warn($this->key(), 'b', 'Datei fehlt: media/b_2.jpg');
            $report->warn($this->key(), 'c', 'Einzelfall');
        }
    };
    $registry = new ImporterRegistry;
    $registry->register('viewerships', $importer::class);
    app()->instance(ImporterRegistry::class, $registry);
    app()->instance($importer::class, $importer);
    $path = storage_path('framework/testing/report-grouped.json');
    @mkdir(dirname($path), 0777, true);

    test()->artisan('stvc:import', ['types' => ['viewerships'], '--report' => $path, '--no-reindex' => true])
        ->expectsOutputToContain('Häufigste Warnungen')
        ->expectsTable(['Typ', 'Anzahl', 'Meldung'], [
            ['viewerships', 5, 'marktanteil auf # abgeschnitten, ohne Wert importiert'],
            ['viewerships', 2, 'Datei fehlt: …'],
            ['viewerships', 1, 'Einzelfall'],
        ])
        ->assertSuccessful();

    $data = json_decode(file_get_contents($path), true);
    expect($data['warnings'])->toHaveCount(8)
        ->and($data['warning_summary'][0])->toBe(['type' => 'viewerships', 'message' => 'marktanteil auf # abgeschnitten, ohne Wert importiert', 'count' => 5]);
    @unlink($path);
});

it('adds media and redirects in registry order when a body-owning type is requested', function () {
    $ran = [];

    foreach (['authors', 'articles', 'media', 'comments', 'redirects'] as $key) {
        registerImporter($key, function () use (&$ran, $key) {
            $ran[] = $key;
        });
    }

    test()->artisan('stvc:import', ['types' => ['redirects', 'articles'], '--no-reindex' => true])
        ->expectsOutputToContain('Inhalte werden neu geschrieben, daher laufen auch: media')
        ->assertSuccessful();

    expect($ran)->toBe(['articles', 'media', 'redirects']);

    $ran = [];
    test()->artisan('stvc:import', ['types' => ['authors', 'comments'], '--no-reindex' => true])
        ->doesntExpectOutputToContain('Inhalte werden neu geschrieben')
        ->assertSuccessful();

    expect($ran)->toBe(['authors', 'comments']);
});

it('warns per record with the number of e-mail addresses LegacyText removed', function () {
    registerImporter('authors', function () {
        $this->up(Author::class, 1, function (Author $a) {
            $a->fill(['name' => LegacyText::plain('Anna anna%40example.org').LegacyText::plain('b%26%2364%3Bexample.org')]);
        });
        $this->up(Author::class, 2, fn (Author $a) => $a->fill(['name' => (string) LegacyText::plain('Bert')]));
    });
    $path = storage_path('framework/testing/report-emails.json');

    importWithReport(['authors'], $path, ['--no-reindex' => true])->assertSuccessful();

    $warnings = collect(reportData($path)['warnings']);

    expect(Author::query()->orderBy('id')->pluck('name')->all())->toBe(['Anna', 'Bert'])
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0])->toBe(['type' => 'authors', 'legacy_ref' => 'test:1', 'message' => '2 E-Mail-Adresse(n)/mailto-Link(s) entfernt']);
    @unlink($path);
});
