<?php

use App\Import\Importers\FileArchiveImporter;
use App\Import\Legacy\LegacyHtmlPage;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Series;
use App\Publishing\PublicationStatus;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\File;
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

/**
 * @param  array<string, mixed>  $report
 * @return list<string>
 */
function warningsFor(array $report, string $relative): array
{
    return collect($report['warnings'])->where('legacy_ref', 'file:'.$relative)->pluck('message')->values()->all();
}

/**
 * @param  array<string, mixed>  $report
 */
function skipCount(array $report, string $reason): int
{
    return (int) collect($report['skip_reasons'])->where('type', 'files')->firstWhere('reason', $reason)['count'];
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
        ->and($page->contentImages())->toBe(['../media/intern/team.jpg'])
        ->and($page->contentHtml())->not->toContain('Ihr Standort')
        ->and($page->contentHtml())->not->toContain('Focusinhalt')
        ->and($page->contentHtml())->not->toContain('Sie befinden sich hier');
});

it('falls back to the document title without the site prefix', function () {
    $page = LegacyHtmlPage::fromString('<html><head><title>Star Trek Voyager Center - Trek 2002</title></head><body><p>Text</p></body></html>');

    expect($page->title())->toBe('Trek 2002');
});

it('removes e-mail addresses from plain text', function () {
    $page = LegacyHtmlPage::fromString('<div id="inhalt"><p>Schreibt an max.muster+stvc@mail.example.org oder an info@example.de!</p></div>');

    expect($page->contentHtml())->toBe('<p>Schreibt an  oder an !</p>')
        ->and($page->removedEmails())->toBe(2);
});

it('removes e-mail addresses from attribute values and non-mailto links', function () {
    $page = LegacyHtmlPage::fromString(
        '<div id="inhalt"><p><img src="bild.jpg" alt="Foto: a@example.org" title="b@example.org">'
        .'<a href="https://example.org/?an=c@example.org">Formular</a>'
        .'<input value="d@example.org"></p></div>'
    );

    expect($page->contentHtml())->not->toContain('@')
        ->and($page->contentHtml())->toContain('alt="Foto: "')
        ->and($page->contentHtml())->toContain('Formular')
        ->and($page->removedEmails())->toBe(4);
});

it('removes e-mail addresses from the title', function () {
    $page = LegacyHtmlPage::fromString('<div id="inhalt"><h3>Kontakt: webmaster@example.org</h3><p>Text</p></div>');

    expect($page->title())->toBe('Kontakt:')
        ->and($page->removedEmails())->toBe(1);
});

it('finds the first plausible date in a newsletter text', function () {
    expect(FileArchiveImporter::dateInText('Sternzeit 20.3.84, Ausgabe vom 18.05.2000')?->toDateString())->toBe('2000-05-18')
        ->and(FileArchiveImporter::dateInText('Erschienen am 17. Juli 2001')?->toDateString())->toBe('2001-07-17')
        ->and(FileArchiveImporter::dateInText('Am 3.4.2001 und 22.3.2233')?->toDateString())->toBe('2001-04-03')
        ->and(FileArchiveImporter::dateInText('22.3.1931 oder 31.02.2000'))->toBeNull();
});

it('imports a technikcenter file page with the fallback date and a warning', function () {
    $report = importFiles();

    $page = filePage('technikcenter/phaser.php');

    expect($page)->not->toBeNull()
        ->and($page->title)->toBe('Phaser & Phaserbänke')
        ->and($page->section->slug)->toBe('technikcenter')
        ->and($page->status)->toBe(PublicationStatus::Published)
        ->and($page->published_at->format('Y-m-d H:i e'))->toBe(FileArchiveImporter::FALLBACK_DATE.' 00:00 Europe/Berlin')
        ->and($page->body)->toContain('Größenangaben')
        ->and($page->body)->not->toContain('<img')
        ->and($page->body)->not->toContain('@')
        ->and(warningsFor($report, 'technikcenter/phaser.php'))->toContain('kein Datum bekannt, published_at = '.FileArchiveImporter::FALLBACK_DATE);
});

it('strips e-mail addresses and mailto links with a warning and keeps content images with a warning', function () {
    $report = importFiles();

    $page = filePage('intern/geschichte.php');
    $warnings = warningsFor($report, 'intern/geschichte.php');

    expect($page->section->slug)->toBe('stvc-geschichte')
        ->and($page->body)->toContain('das Postfach')
        ->and($page->body)->toContain('src="../media/intern/team.jpg"')
        ->and($page->body)->not->toContain('mailto')
        ->and($page->body)->not->toContain('@')
        ->and($warnings)->toContain('2 E-Mail-Adresse(n)/mailto-Link(s) entfernt')
        ->and($warnings)->toContain('content_image:../media/intern/team.jpg')
        ->and(filePage('intern/rechtenavigation.inc.php'))->toBeNull();
});

it('skips the year index page and dates year review pages to the 31st of December', function () {
    $report = importFiles();

    $article = filePage('dossiers/jahresrueckblicke/trek2000/voyager2000.php');

    expect(filePage('dossiers/jahresrueckblicke/trek2000/index.php'))->toBeNull()
        ->and(skipCount($report, 'index_page'))->toBe(1)
        ->and($article->section->slug)->toBe('jahresrueckblicke')
        ->and(ArchiveSection::count())->toBe(ArchiveSection::distinct()->count('title'))
        ->and($article->title)->toBe('"Test Weekly" Special: "Trek 2000" – Voyager 2000')
        ->and($article->published_at->format('Y-m-d H:i e'))->toBe('2000-12-31 00:00 Europe/Berlin')
        ->and($article->body)->toContain('fünfte Staffel')
        ->and($article->body)->toContain('src="bilder/szene1.jpg"')
        ->and($article->body)->not->toContain('@')
        ->and(warningsFor($report, 'dossiers/jahresrueckblicke/trek2000/voyager2000.php'))->toContain('content_image:bilder/szene1.jpg');
});

it('attaches .doc files of a skipped year index to the first page of the folder', function () {
    $report = importFiles();

    $first = filePage('dossiers/jahresrueckblicke/trek2000/voyager2000.php');
    $media = $first->getMedia('attachments');

    expect($media)->toHaveCount(1)
        ->and($media->first()->file_name)->toBe('Trekmedia.doc')
        ->and($media->first()->getCustomProperty('legacy_path'))->toBe('dossiers/jahresrueckblicke/trek2000/Trekmedia.doc')
        ->and(file_exists(legacyFixturePath('dossiers/jahresrueckblicke/trek2000/Trekmedia.doc')))->toBeTrue()
        ->and(implode("\n", warningsFor($report, 'dossiers/jahresrueckblicke/trek2000/Trekmedia.doc')))->toContain('erste Seite');
});

it('warns once per unsupported file in the year folders', function () {
    $report = importFiles();

    expect(warningsFor($report, 'dossiers/jahresrueckblicke/trek2000/Notizen.txt'))->toHaveCount(1)
        ->and(warningsFor($report, 'dossiers/jahresrueckblicke/trek2000/graphics/conventions/IMAGES1.HTM'))->toHaveCount(1)
        ->and(warningsFor($report, 'dossiers/jahresrueckblicke/trek2000/style.css'))->toBe([]);
});

it('imports newsletters with the date from their text, otherwise the fallback date', function () {
    $report = importFiles();

    $page = filePage('dossiers/newsletterarchiv/ausgabe1.html');
    $special = filePage('dossiers/newsletterarchiv/spezialausgabe.html');

    expect($page->section->slug)->toBe('newsletter-archiv')
        ->and($page->title)->toBe('TEST CENTER Test Weekly - Newsletter – Ausgabe 1')
        ->and($page->published_at->format('Y-m-d H:i e'))->toBe('2000-05-18 00:00 Europe/Berlin')
        ->and($page->body)->toContain('erfundenen Ausgabe unseres Rundbriefs')
        ->and($page->body)->toContain('nächste Woche')
        ->and(warningsFor($report, 'dossiers/newsletterarchiv/ausgabe1.html'))->toBe([])
        ->and($special->published_at->toDateString())->toBe(FileArchiveImporter::FALLBACK_DATE)
        ->and(warningsFor($report, 'dossiers/newsletterarchiv/spezialausgabe.html'))->toContain('kein Datum bekannt, published_at = '.FileArchiveImporter::FALLBACK_DATE);
});

it('fills empty series descriptions from the first info page, further pages become archive pages', function () {
    $this->legacyRow('serien', ['id' => 3, 'titel' => 'Das nächste Jahrhundert']);
    $this->legacyRow('serien', ['id' => 4, 'titel' => 'Deep Space Nine']);
    $report = importFiles('series', 'files');

    $tng = Series::findByLegacy('stvcwebsite.serien', 3);
    $ds9 = Series::findByLegacy('stvcwebsite.serien', 4);

    expect($tng->description)->toContain('erfundene Einführung in die Serie')
        ->and(Series::findByLegacy('file', 'serienguide/tng/infos/infos_1.php')?->is($tng))->toBeTrue()
        ->and(filePage('serienguide/tng/infos/infos_1.php'))->toBeNull()
        ->and(filePage('serienguide/tng/infos/infos_2.php')->section->slug)->toBe('stvc-geschichte')
        ->and(filePage('serienguide/tng/infos/infos_2.php')->title)->toBe('Wissenswertes zur Serie')
        ->and($ds9->description)->toContain('erfundene Einführung zur Raumstation')
        ->and(Series::findByLegacy('file', 'serienguide/ds9/infos/infos_1.php')?->is($ds9))->toBeTrue()
        ->and(warningsFor($report, 'serienguide/ds9/infos/infos_1.php'))->toBe([]);
});

it('puts info pages of a series that was not imported into stvc-geschichte with a warning', function () {
    $report = importFiles();

    $page = filePage('serienguide/farscape/infos/infos_1.php');

    expect($page->section->slug)->toBe('stvc-geschichte')
        ->and($page->title)->toBe('Über Farscape')
        ->and(warningsFor($report, 'serienguide/farscape/infos/infos_1.php'))->toContain("Serie 'farscape' nicht importiert, Seite landet in stvc-geschichte");
});

it('skips empty and unreadable files with a warning', function () {
    $root = sys_get_temp_dir().'/stvc-files-'.uniqid();
    File::ensureDirectoryExists("{$root}/technikcenter");
    file_put_contents("{$root}/technikcenter/leer.php", "<?php\ninclude ('../beginn.inc.php');\n?>\n");
    file_put_contents("{$root}/technikcenter/gesperrt.php", '<html><body><p>Text</p></body></html>');
    chmod("{$root}/technikcenter/gesperrt.php", 0);
    config(['stvc.legacy.public_html' => $root]);

    try {
        $report = importFiles();
    } finally {
        chmod("{$root}/technikcenter/gesperrt.php", 0644);
        File::deleteDirectory($root);
    }

    expect(ArchivePage::count())->toBe(0)
        ->and(skipCount($report, 'empty'))->toBe(1)
        ->and(skipCount($report, 'unreadable'))->toBe(1)
        ->and(warningsFor($report, 'technikcenter/leer.php'))->toBe(['ohne Inhalt, nicht importiert'])
        ->and(implode("\n", warningsFor($report, 'technikcenter/gesperrt.php')))->toContain('nicht lesbar');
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
        ->and(skipCount($report, 'duplicate_of_database_page'))->toBe(1);
});

it('reports skipped instead of failing when public_html is not configured', function () {
    config(['stvc.legacy.public_html' => null]);

    $report = importFiles();

    expect(ArchivePage::count())->toBe(0)
        ->and(skipCount($report, 'no_public_html'))->toBe(1);
});

it('is idempotent', function () {
    $this->legacyRow('serien', ['id' => 3, 'titel' => 'Das nächste Jahrhundert']);
    importFiles('series', 'files');
    $pages = ArchivePage::count();

    $report = importFiles('series', 'files');

    expect(ArchivePage::count())->toBe($pages)
        ->and($report['counts']['files']['created'])->toBe(0)
        ->and($report['counts']['files']['updated'])->toBe(0)
        ->and(filePage('dossiers/jahresrueckblicke/trek2000/voyager2000.php')->getMedia('attachments'))->toHaveCount(1)
        ->and(Series::findByLegacy('stvcwebsite.serien', 3)->description)->toContain('erfundene Einführung');
});

// Probelauf (Task 12): 20 Newsletter-Seiten hiessen "STAR TREK VOYAGER - CENTER Star Trek Weekly - Newsletter – Ausgabe 6".
it('strips the upper-case site name from document titles', function () {
    $page = LegacyHtmlPage::fromString('<html><head><title>STAR TREK VOYAGER - CENTER Star Trek Weekly - Newsletter</title></head><body><p>Text</p></body></html>');

    expect($page->title())->toBe('Star Trek Weekly - Newsletter');
});
