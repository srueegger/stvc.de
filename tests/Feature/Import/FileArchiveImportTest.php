<?php

use App\Import\Legacy\LegacyHtmlPage;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Series;
use App\Publishing\PublicationStatus;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => legacyFixturePath()]);
});

function legacyFixturePath(string $relative = ''): string
{
    return rtrim(base_path('tests/Fixtures/Legacy/public_html/'.$relative), '/');
}

/**
 * Runs the given import keys and returns the decoded report.
 *
 * @return array<string, mixed>
 */
function importFiles(string ...$keys): array
{
    $path = storage_path('framework/testing/file-import.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => $keys ?: ['files'], '--report' => $path, '--no-reindex' => true])->assertSuccessful();

    return json_decode(file_get_contents($path), true);
}

function filePage(string $relative): ?ArchivePage
{
    return ArchivePage::findByLegacy('file', $relative);
}

it('reads an old table layout page: title from the breadcrumb, text from the largest cell', function () {
    $page = LegacyHtmlPage::fromFile(legacyFixturePath('technikcenter/phaser.php'));

    expect($page->title())->toBe('Phaser & Phaserbänke')
        ->and($page->contentHtml())->toContain('ausschließlich zur Verteidigung')
        ->and($page->contentHtml())->toContain('Größenangaben')
        ->and($page->contentHtml())->not->toContain('spacer.gif')
        ->and($page->contentHtml())->not->toContain('position_')
        ->and($page->contentHtml())->not->toContain('graphics/')
        ->and($page->contentHtml())->not->toContain('Sie sind hier')
        ->and($page->contentHtml())->not->toContain('phpMyCoCo')
        ->and($page->contentHtml())->not->toContain('_paq');
});

it('reads a newer layout page from #inhalt without the section labels', function () {
    $page = LegacyHtmlPage::fromFile(legacyFixturePath('intern/geschichte.php'));

    expect($page->title())->toBe('Die Geschichte des Testclubs')
        ->and($page->contentHtml())->toContain('Gegründet in einer erfundenen Garage')
        ->and($page->contentHtml())->toContain('media/intern/team.jpg')
        ->and($page->contentHtml())->not->toContain('Ihr Standort')
        ->and($page->contentHtml())->not->toContain('Focusinhalt')
        ->and($page->contentHtml())->not->toContain('Sie befinden sich hier');
});

it('falls back to the document title without the site prefix', function () {
    $page = LegacyHtmlPage::fromString('<html><head><title>Star Trek Voyager Center - Trek 2002</title></head><body><p>Text</p></body></html>');

    expect($page->title())->toBe('Trek 2002');
});

it('imports a technikcenter file page as published archive page', function () {
    importFiles();

    $page = filePage('technikcenter/phaser.php');

    expect($page)->not->toBeNull()
        ->and($page->title)->toBe('Phaser & Phaserbänke')
        ->and($page->section->slug)->toBe('technikcenter')
        ->and($page->status)->toBe(PublicationStatus::Published)
        ->and($page->published_at->timestamp)->toBe(filemtime(legacyFixturePath('technikcenter/phaser.php')))
        ->and($page->body)->toContain('Größenangaben')
        ->and($page->body)->not->toContain('<img')
        ->and($page->body)->not->toContain('@');
});

it('skips technikcenter files that the database import already brought in', function () {
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Erika', 'nachname' => 'Beispiel']);
    $this->legacyRow('struktur_5', [
        'rubriken_id' => 12, 'titel' => 'Phaser & Phaserbänke', 'inhalt' => '<p>Neuere Fassung</p>',
        'erstellungsdatum' => 1051783200, 'redakteur_id' => 3, 'aktiv' => '1',
    ]);

    $report = importFiles('authors', 'archive', 'files');

    expect(filePage('technikcenter/phaser.php'))->toBeNull()
        ->and(ArchivePage::where('title', 'Phaser & Phaserbänke')->count())->toBe(1)
        ->and(collect($report['skip_reasons'])->pluck('reason'))->toContain('duplicate_of_database_page');
});

it('strips e-mail addresses and mailto links with a warning', function () {
    $report = importFiles();

    $page = filePage('intern/geschichte.php');
    $warnings = collect($report['warnings'])->pluck('message', 'legacy_ref');

    expect($page->section->slug)->toBe('stvc-geschichte')
        ->and($page->body)->toContain('das Postfach')
        ->and($page->body)->not->toContain('mailto')
        ->and($page->body)->not->toContain('@')
        ->and($warnings['file:intern/geschichte.php'])->toContain('E-Mail')
        ->and(filePage('intern/rechtenavigation.inc.php'))->toBeNull();
});

it('attaches .doc files to the year page of the same folder', function () {
    importFiles();

    $year = filePage('dossiers/jahresrueckblicke/trek2000/index.php');
    $article = filePage('dossiers/jahresrueckblicke/trek2000/voyager2000.php');
    $media = $year->getMedia('attachments');

    expect($year->section->slug)->toBe('jahresruckblicke')
        ->and($year->title)->toBe('"Test Weekly" Special: "Trek 2000"')
        ->and($article->title)->toBe('"Test Weekly" Special: "Trek 2000" – Voyager 2000')
        ->and($article->body)->toContain('fünfte Staffel')
        ->and(ArchiveSection::count())->toBe(ArchiveSection::distinct()->count('title'))
        ->and($media)->toHaveCount(1)
        ->and($media->first()->file_name)->toBe('Trekmedia.doc')
        ->and($media->first()->getCustomProperty('legacy_path'))->toBe('dossiers/jahresrueckblicke/trek2000/Trekmedia.doc')
        ->and(file_exists(legacyFixturePath('dossiers/jahresrueckblicke/trek2000/Trekmedia.doc')))->toBeTrue();
});

it('imports newsletters into the newsletter archive section', function () {
    importFiles();

    $page = filePage('dossiers/newsletterarchiv/ausgabe1.html');

    expect($page->section->slug)->toBe('newsletter-archiv')
        ->and($page->title)->toBe('TEST CENTER Test Weekly - Newsletter – Ausgabe 1')
        ->and($page->body)->toContain('erfundenen Ausgabe unseres Rundbriefs')
        ->and($page->body)->toContain('nächste Woche');
});

it('fills an empty series description from the first info page, further pages become archive pages', function () {
    $this->legacyRow('serien', ['id' => 3, 'titel' => 'Das nächste Jahrhundert']);
    importFiles('series', 'files');

    $series = Series::findByLegacy('stvcwebsite.serien', 3);

    expect($series->description)->toContain('erfundene Einführung in die Serie')
        ->and(Series::findByLegacy('file', 'serienguide/tng/infos/infos_1.php')?->is($series))->toBeTrue()
        ->and(filePage('serienguide/tng/infos/infos_1.php'))->toBeNull()
        ->and(filePage('serienguide/tng/infos/infos_2.php')->section->slug)->toBe('stvc-geschichte')
        ->and(filePage('serienguide/tng/infos/infos_2.php')->title)->toBe('Wissenswertes zur Serie');
});

it('reports skipped instead of failing when public_html is not configured', function () {
    config(['stvc.legacy.public_html' => null]);

    $report = importFiles();

    expect(ArchivePage::count())->toBe(0)
        ->and(collect($report['skip_reasons'])->firstWhere('type', 'files')['reason'])->toBe('no_public_html');
});

it('is idempotent', function () {
    $this->legacyRow('serien', ['id' => 3, 'titel' => 'Das nächste Jahrhundert']);
    importFiles('series', 'files');
    $pages = ArchivePage::count();
    $year = filePage('dossiers/jahresrueckblicke/trek2000/index.php');

    $report = importFiles('series', 'files');

    expect(ArchivePage::count())->toBe($pages)
        ->and($report['counts']['files']['created'])->toBe(0)
        ->and($report['counts']['files']['updated'])->toBe(0)
        ->and($year->fresh()->getMedia('attachments'))->toHaveCount(1)
        ->and(Series::findByLegacy('stvcwebsite.serien', 3)->description)->toContain('erfundene Einführung');
});
