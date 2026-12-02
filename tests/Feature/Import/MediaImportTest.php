<?php

use App\Import\Legacy\LegacyMediaLocator;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Series;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Fixture files (tiny generated images) live in tests/Fixtures/Legacy/public_html/media
 * and tests/Fixtures/Legacy/public_html/archivtest.
 */
beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);

    foreach ([3 => 'artikel', 6 => 'voyager', 8 => 'serienguide'] as $id => $folder) {
        $this->legacyRow('bereiche', ['id' => $id, 'titel' => ucfirst($folder), 'ordnername' => $folder]);
    }

    foreach ([
        [9, 3, 'news', 'news', null],
        [20, 6, 'infos', 'infos', null],
        [21, 6, 'episodenguide', 'episode', 1],
        [24, 6, 'episodenbilder', 'episodenbilder', 1],
        [25, 6, 'bilderdercrew', 'bilderdercrew', null],
        [26, 6, 'schiffsbilder', 'schiffsbild', null],
        [27, 6, 'wallpapers', 'wallpaper', null],
        [43, 8, 'raw:tng/episodenguide', 'episode', 3],
    ] as [$id, $area, $folder, $prefix, $series]) {
        $this->legacyRow('rubriken', [
            'id' => $id, 'bereiche_id' => $area, 'titel' => $folder, 'ordnername' => $folder,
            'dateinamepraefix' => $prefix, 'serien_id' => $series,
        ]);
    }
});

/**
 * Runs the media import and returns the decoded report.
 *
 * @return array<string, mixed>
 */
function importMedia(): array
{
    $path = storage_path('framework/testing/media-import.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => ['media'], '--report' => $path, '--no-reindex' => true])->assertSuccessful();

    return json_decode(file_get_contents($path), true);
}

/**
 * @param  array<string, mixed>  $report
 * @return list<string>
 */
function mediaWarnings(array $report, string $ref): array
{
    return collect($report['warnings'])->where('legacy_ref', $ref)->pluck('message')->values()->all();
}

/**
 * Target file name of a copied body image: safe name plus a hash of the legacy path.
 */
function bodyImageName(string $legacyPath): string
{
    return pathinfo(str_replace(' ', '-', basename($legacyPath)), PATHINFO_FILENAME).'-'.substr(hash('sha256', $legacyPath), 0, 8).'.'.pathinfo($legacyPath, PATHINFO_EXTENSION);
}

function newsArticle(int $erstellungsdatum, array $attributes = []): Article
{
    $id = test()->legacyRow('struktur_17', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'titel' => 'Meldung', 'erstellungsdatum' => $erstellungsdatum]);
    $article = Article::factory()->create($attributes + ['title' => 'Meldung', 'body' => '<p>Text</p>']);
    $article->assignLegacyId('stvcwebsite.struktur_17', $id);

    return $article;
}

/**
 * VOY (serien 1) with episode 5 and TNG (serien 3) with episode 0.
 */
function seriesWithEpisodes(): void
{
    test()->legacyRow('serien', ['id' => 1, 'titel' => 'Raumschiff Voyager']);
    test()->legacyRow('serien', ['id' => 3, 'titel' => 'Das nächste Jahrhundert']);
    test()->legacyRow('episoden', ['id' => 50, 'serien_id' => 1, 'staffelnummer' => 1, 'episodennummer' => 5, 'titel' => 'Die Wolke']);
    test()->legacyRow('episoden', ['id' => 60, 'serien_id' => 3, 'staffelnummer' => 1, 'episodennummer' => 0, 'titel' => 'Der Mächtige']);
    runImport('series', 'episodes')->assertSuccessful();
}

it('locates covers and numbered images in the legacy media folders', function () {
    $locator = new LegacyMediaLocator(base_path('tests/Fixtures/Legacy/public_html'));

    expect($locator->cover(9, 1037203414))->toBe('media/artikel/news/news_1037203414_titel.jpg')
        ->and($locator->cover(9, 1037203415))->toBe('media/artikel/news/vorschaubilder/news_1037203415_titel.jpg')
        ->and($locator->cover(9, 1))->toBeNull()
        ->and($locator->cover(43, 0))->toBe('media/serienguide/tng/episodenguide/episode_0_titel.jpg')
        ->and($locator->gallery(24, 5))->toBe([
            1 => 'media/voyager/episodenbilder/episodenbilder_5_1.jpg',
            2 => 'media/voyager/episodenbilder/episodenbilder_5_2.jpg',
            10 => 'media/voyager/episodenbilder/episodenbilder_5_10.jpg',
        ])
        ->and($locator->gallery(9, 1037203414))->toBe([1 => 'media/artikel/news/news_1037203414_1.jpg'])
        ->and($locator->gallery(99, 1))->toBe([]);
});

it('attaches the news cover by the erstellungsdatum index with caption', function () {
    $article = newsArticle(1037203414);
    $this->legacyRow('mediakommentare', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1037203414, 'medianummer' => 0, 'kommentar' => 'Marina Sirtis']);

    importMedia();

    $cover = $article->fresh()->getFirstMedia('cover');
    expect($cover)->not->toBeNull()
        ->and($cover->getCustomProperty('legacy_path'))->toBe('media/artikel/news/news_1037203414_titel.jpg')
        ->and($cover->getCustomProperty('caption'))->toBe('Marina Sirtis')
        ->and(is_file(base_path('tests/Fixtures/Legacy/public_html/media/artikel/news/news_1037203414_titel.jpg')))->toBeTrue();
});

it('falls back to the thumbnail when the original is missing and warns', function () {
    $article = newsArticle(1037203415);

    $report = importMedia();

    expect($article->fresh()->getFirstMedia('cover')->getCustomProperty('legacy_path'))
        ->toBe('media/artikel/news/vorschaubilder/news_1037203415_titel.jpg')
        ->and(collect($report['warnings'])->pluck('message')->filter(fn ($m) => str_contains($m, 'nur Vorschaubild'))->count())->toBe(1);
});

it('appends extra news images to the body with a relative url', function () {
    $article = newsArticle(1037203414);
    $this->legacyRow('mediakommentare', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1037203414, 'medianummer' => 1, 'kommentar' => 'Archer & T\'Pol']);

    importMedia();

    $target = "articles/{$article->id}/".bodyImageName('media/artikel/news/news_1037203414_1.jpg');
    Storage::disk('public')->assertExists($target);
    expect($article->fresh()->body)->toContain('<img src="/storage/'.$target.'" alt="Archer &amp; T&#039;Pol" />')
        ->and($article->fresh()->body)->toStartWith('<p>Text</p>');
});

it('replaces legacy media placeholders with the extra image and drops leftovers', function (string $placeholder) {
    $article = newsArticle(1037203414, ['body' => "<p>Vorher {$placeholder} nachher {m}galerie{.m} {media [2][links] media}</p>"]);

    importMedia();

    $body = $article->fresh()->body;
    expect($body)->toContain('<p>Vorher <img src="/storage/articles/'.$article->id.'/'.bodyImageName('media/artikel/news/news_1037203414_1.jpg').'"')
        ->and($body)->not->toContain('{m}')
        ->and($body)->not->toContain('{media [')
        ->and(substr_count($body, '<img'))->toBe(1);
})->with(['{m}1|links{.m}', '{media [1][zentriert] media}']);

it('warns about a referenced media file that does not exist', function () {
    newsArticle(1037203499);
    $this->legacyRow('mediakommentare', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1037203499, 'medianummer' => 3, 'kommentar' => 'Fehlt']);

    $report = importMedia();

    expect(collect($report['warnings'])->pluck('message')->filter(fn ($m) => str_contains($m, 'Datei fehlt'))->count())->toBe(1);
});

it('attaches episode covers by the raw episodennummer and the episode gallery in number order', function () {
    seriesWithEpisodes();
    $this->legacyRow('struktur_15', ['rubriken_id' => 24, 'unterteilung_id' => 1, 'episodennummer' => 5, 'aktiv' => '1']);

    importMedia();

    $episode = Episode::findByLegacy('stvcwebsite.episoden', 50);
    $tng = Episode::findByLegacy('stvcwebsite.episoden', 60);

    expect($episode->getFirstMedia('cover')->getCustomProperty('legacy_path'))->toBe('media/voyager/episodenguide/episode_5_titel.gif')
        ->and($tng->getFirstMedia('cover')->getCustomProperty('legacy_path'))->toBe('media/serienguide/tng/episodenguide/episode_0_titel.jpg')
        ->and($episode->getMedia('gallery')->map(fn (Media $m) => $m->getCustomProperty('legacy_path'))->all())->toBe([
            'media/voyager/episodenbilder/episodenbilder_5_1.jpg',
            'media/voyager/episodenbilder/episodenbilder_5_2.jpg',
            'media/voyager/episodenbilder/episodenbilder_5_10.jpg',
        ]);
});

it('does not create webp conversions for gif images', function () {
    seriesWithEpisodes();

    importMedia();

    $gif = Episode::findByLegacy('stvcwebsite.episoden', 50)->getFirstMedia('cover');
    $jpg = Episode::findByLegacy('stvcwebsite.episoden', 60)->getFirstMedia('cover');

    expect($gif->mime_type)->toBe('image/gif')
        ->and($gif->hasGeneratedConversion('thumb'))->toBeFalse()
        ->and($jpg->hasGeneratedConversion('thumb'))->toBeTrue();
});

it('attaches crew, wallpaper and ship images to the series gallery with caption', function () {
    seriesWithEpisodes();
    $this->legacyRow('struktur_19', ['id' => 1, 'rubriken_id' => 25, 'unterteilung_id' => 1, 'reihenfolge' => 1, 'bezeichnung' => 'Kathryn Janeway']);
    $this->legacyRow('struktur_20', ['id' => 1, 'rubriken_id' => 27, 'bezeichnung' => 'Voyager im Nebel']);
    $this->legacyRow('struktur_21', ['id' => 1, 'rubriken_id' => 26, 'bezeichnung' => 'Voyager']);

    importMedia();

    $gallery = Series::findByLegacy('stvcwebsite.serien', 1)->getMedia('gallery');
    $byPath = $gallery->keyBy(fn (Media $m) => $m->getCustomProperty('legacy_path'));

    expect($gallery)->toHaveCount(3)
        ->and($byPath['media/voyager/bilderdercrew/bilderdercrew_1_1.jpg']->getCustomProperty('caption'))->toBe('Kathryn Janeway')
        ->and($byPath['media/voyager/bilderdercrew/bilderdercrew_1_1.jpg']->getCustomProperty('category'))->toBe('crew')
        ->and($byPath['media/voyager/wallpapers/wallpaper_1_1.jpg']->getCustomProperty('caption'))->toBe('Voyager im Nebel')
        ->and($byPath['media/voyager/schiffsbilder/schiffsbild_1_1.jpg']->getCustomProperty('category'))->toBe('ship')
        // wallpaper_1_2.jpg is the same picture in a smaller size: only the largest one is kept
        ->and($byPath->has('media/voyager/wallpapers/wallpaper_1_2.jpg'))->toBeFalse();
});

it('attaches the character cover', function () {
    $this->legacyRow('struktur_7', ['id' => 18, 'rubriken_id' => 20, 'charaktername' => 'Tuvok']);
    $character = Character::factory()->create();
    $character->assignLegacyId('stvcwebsite.struktur_7', 18);

    importMedia();

    expect($character->fresh()->getFirstMedia('cover')->getCustomProperty('legacy_path'))->toBe('media/voyager/infos/infos_18_titel.jpg');
});

it('copies relative content images of file pages and rewrites the src', function () {
    $page = ArchivePage::factory()->create(['body' => '<p>Bild: <img src="bilder/bild%20eins.jpg" alt="Eins" /> und <img src="bilder/fehlt.jpg" alt="Weg" /></p>']);
    $page->assignLegacyId('file', 'archivtest/seite.php');

    $report = importMedia();

    $target = "archive/{$page->id}/".bodyImageName('archivtest/bilder/bild eins.jpg');
    Storage::disk('public')->assertExists($target);
    expect($page->fresh()->body)->toContain('<img src="/storage/'.$target.'" alt="Eins" />')
        ->and($page->fresh()->body)->not->toContain('fehlt.jpg')
        ->and(mediaWarnings($report, 'file:archivtest/seite.php'))->toBe(['Datei fehlt: archivtest/bilder/fehlt.jpg']);
});

it('removes legacy video placeholders with one warning each, also without images', function () {
    $news = newsArticle(1037203400, ['body' => '<p>Seht: {media}http://www.youtube.com/watch?v=abc{.media}</p><p>{media}http://example.org/v2{.media} Ende</p>']);
    $page = ArchivePage::factory()->create(['body' => '<p>Film {media}http://example.org/v3{.media}</p>']);
    $page->assignLegacyId('stvcwebsite.struktur_5', 77);

    $report = importMedia();

    $videoWarnings = collect($report['warnings'])->filter(fn ($w) => str_starts_with($w['message'], 'Video-Platzhalter entfernt'));
    expect($news->fresh()->body)->toBe('<p>Seht: </p><p> Ende</p>')
        ->and($page->fresh()->body)->toBe('<p>Film </p>')
        ->and($videoWarnings)->toHaveCount(3)
        ->and($videoWarnings->pluck('message')->first())->toContain('http://www.youtube.com/watch?v=abc');

    $second = importMedia();

    expect(collect($second['warnings'])->filter(fn ($w) => str_starts_with($w['message'], 'Video-Platzhalter')))->toHaveCount(0)
        ->and($news->fresh()->body)->toBe('<p>Seht: </p><p> Ende</p>');
});

it('gives files with the same name from different folders distinct targets', function () {
    $page = ArchivePage::factory()->create(['body' => '<p><img src="bilder/bild%20eins.jpg" alt="A" /><img src="andere/bild-eins.jpg" alt="B" /></p>']);
    $page->assignLegacyId('file', 'archivtest/seite.php');

    importMedia();

    $first = "archive/{$page->id}/".bodyImageName('archivtest/bilder/bild eins.jpg');
    $second = "archive/{$page->id}/".bodyImageName('archivtest/andere/bild-eins.jpg');
    Storage::disk('public')->assertExists([$first, $second]);
    expect($first)->not->toBe($second)
        ->and($page->fresh()->body)->toContain('/storage/'.$first)
        ->and($page->fresh()->body)->toContain('/storage/'.$second);
});

it('refuses content images outside public_html', function () {
    $page = ArchivePage::factory()->create(['body' => '<p>X <img src="../../../../etc/passwd" alt="P" /></p>']);
    $page->assignLegacyId('file', 'archivtest/seite.php');

    $report = importMedia();

    expect($page->fresh()->body)->not->toContain('<img')
        ->and(mediaWarnings($report, 'file:archivtest/seite.php'))->toBe(['Datei fehlt: ../../../../etc/passwd'])
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('warns about a thumbnail fallback only when the image is created', function () {
    newsArticle(1037203415);

    importMedia();
    $second = importMedia();

    expect(collect($second['warnings'])->filter(fn ($w) => str_contains($w['message'], 'nur Vorschaubild')))->toHaveCount(0);
});

it('creates no new media and no duplicate body images on a second run', function () {
    seriesWithEpisodes();
    $this->legacyRow('struktur_15', ['rubriken_id' => 24, 'unterteilung_id' => 1, 'episodennummer' => 5, 'aktiv' => '1']);
    $article = newsArticle(1037203414);
    $page = ArchivePage::factory()->create(['body' => '<p><img src="bilder/bild%20eins.jpg" alt="Eins" /></p>']);
    $page->assignLegacyId('file', 'archivtest/seite.php');

    importMedia();
    $count = Media::count();
    $body = $article->fresh()->body;
    $pageBody = $page->fresh()->body;

    $report = importMedia();

    expect(Media::count())->toBe($count)
        ->and($report['counts']['media']['created'])->toBe(0)
        ->and($article->fresh()->body)->toBe($body)
        ->and($page->fresh()->body)->toBe($pageBody);
});

// Probelauf (Task 12): der zweite Volllauf setzt die Bodys auf den Altstand zurueck; das erneute
// Einbetten bereits kopierter Bilder zaehlte als "created" (441), obwohl keine Datei und kein Media entsteht.
it('counts re-embedding an already copied body image as updated, not created', function () {
    $article = newsArticle(1037203414);
    importMedia();
    $body = $article->fresh()->body;
    $article->fresh()->forceFill(['body' => '<p>Text</p>'])->save();

    $report = importMedia();

    expect($report['counts']['media']['created'])->toBe(0)
        ->and($report['counts']['media']['updated'])->toBe(1)
        ->and($article->fresh()->body)->toBe($body);
});

it('reports a failing record as error and continues with the next records and importers', function () {
    $broken = newsArticle(1037203414);
    $video = newsArticle(1037203400, ['body' => '<p>Seht: {media}http://example.org/v1{.media}</p>']);
    $video->assignLegacyId('stvcwebsite.struktur_17.index', 1037203400);
    $this->legacyRow('artikelkommentare', [
        'rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1037203400,
        'benutzername' => 'Tester', 'kommentar' => 'Schoen', 'angemeldet' => '0', 'erstellungsdatum' => 1060000000,
    ]);
    Article::saving(function (Article $article) use ($broken) {
        if ($article->id === $broken->id) {
            throw new RuntimeException('Speichern fehlgeschlagen');
        }
    });

    $path = storage_path('framework/testing/media-error.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    $this->artisan('stvc:import', ['types' => ['media', 'comments'], '--report' => $path, '--no-reindex' => true])->assertSuccessful();
    $report = json_decode(file_get_contents($path), true);

    expect($report['counts']['media']['errors'])->toBe(1)
        ->and($report['errors'][0]['legacy_ref'])->toBe('struktur_17:'.$broken->legacyIds()->value('legacy_id'))
        ->and($report['errors'][0]['message'])->toContain('Speichern fehlgeschlagen')
        ->and($broken->fresh()->body)->toBe('<p>Text</p>')
        ->and($video->fresh()->body)->toBe('<p>Seht: </p>')
        ->and($report['counts']['comments']['created'])->toBe(1);
});

it('removes video placeholders also when public_html is not configured', function () {
    config(['stvc.legacy.public_html' => null]);
    $news = newsArticle(1037203400, ['body' => '<p>Seht: {media}http://example.org/v1{.media}</p>']);

    $report = importMedia();

    expect($news->fresh()->body)->toBe('<p>Seht: </p>')
        ->and(collect($report['skip_reasons'])->firstWhere('reason', 'no_public_html')['count'])->toBe(1)
        ->and(mediaWarnings($report, "articles:{$news->id}"))->toHaveCount(1);
});
