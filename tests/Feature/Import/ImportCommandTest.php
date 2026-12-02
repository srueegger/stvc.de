<?php

use App\Import\ImporterRegistry;
use App\Import\Importers\Importer;
use App\Import\ImportReport;
use App\Models\Author;
use App\Models\Comment;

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
    app()->instance(ImporterRegistry::class, new ImporterRegistry);

    runImport('series')->assertFailed();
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
