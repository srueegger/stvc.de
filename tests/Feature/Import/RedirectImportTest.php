<?php

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Redirect;
use App\Models\Series;
use App\Routing\ContentUrl;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);

    foreach ([2 => 'aktuell', 3 => 'artikel', 4 => 'dossiers', 6 => 'voyager', 8 => 'serienguide'] as $id => $folder) {
        $this->legacyRow('bereiche', ['id' => $id, 'titel' => ucfirst($folder), 'ordnername' => $folder]);
    }

    foreach ([
        [1, 2, 'schlagzeilen', null, null],
        [9, 3, 'news', 'news', null],
        [12, 4, 'technikcenter', 'technik', null],
        [20, 6, 'infos', 'infos', null],
        [21, 6, 'episodenguide', 'episode', 1],
        [24, 6, 'episodenbilder', 'episodenbilder', 1],
        [43, 8, 'raw:tng/episodenguide', 'episode', 3],
    ] as [$id, $area, $folder, $prefix, $series]) {
        $this->legacyRow('rubriken', [
            'id' => $id, 'bereiche_id' => $area, 'titel' => $folder, 'ordnername' => $folder,
            'dateinamepraefix' => $prefix, 'serien_id' => $series,
        ]);
    }

    $this->legacyRow('serien', ['id' => 1, 'titel' => 'Raumschiff Voyager']);
    $this->legacyRow('serien', ['id' => 3, 'titel' => 'Das nächste Jahrhundert']);
    $this->legacyRow('episoden', ['id' => 50, 'serien_id' => 1, 'staffelnummer' => 1, 'episodennummer' => 5, 'titel' => 'Die Wolke']);
    $this->legacyRow('episoden', ['id' => 60, 'serien_id' => 3, 'staffelnummer' => 1, 'episodennummer' => 0, 'titel' => 'Der Mächtige']);
    runImportersOnly(['series', 'episodes'], storage_path('framework/testing/redirect-setup.json'));
});

function redirectTarget(string $old): ?string
{
    return Redirect::where('from_path', Redirect::normalizePath($old))->value('to_url');
}

function importedNews(int $erstellungsdatum = 1037203414, array $attributes = []): Article
{
    $id = test()->legacyRow('struktur_17', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'titel' => 'Meldung', 'erstellungsdatum' => $erstellungsdatum]);
    $article = Article::factory()->news()->published('2002-11-14')->create($attributes + ['title' => 'Tod einer Legende']);
    $article->assignLegacyId('stvcwebsite.struktur_17', $id);

    return $article;
}

/**
 * @return array<string, mixed>
 */
function importRedirects(): array
{
    $path = storage_path('framework/testing/redirect-import.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => ['redirects'], '--report' => $path, '--no-reindex' => true])->assertSuccessful();

    return json_decode(file_get_contents($path), true);
}

it('redirects old article urls in all spellings', function () {
    $news = importedNews();
    importRedirects();

    foreach ([
        '/artikel/news/news_1037203414.php',
        '/Artikel/News/news_1037203414.stvc',
        'http://www.voyager-center.de/artikel/news/news_1037203414.php',
        '/newssystem/newsanzeigen.php?id=1037203414',
        '/newssystem/newsanzeigen.stvc?id=1037203414',
    ] as $old) {
        expect(redirectTarget($old))->toBe(ContentUrl::for($news), $old);
    }

    expect(ContentUrl::for($news))->toBe('/magazin/news/2002/tod-einer-legende');
});

it('redirects episode guide, alias and gallery urls by the raw legacy episodennummer', function () {
    $this->legacyRow('struktur_3', ['rubriken_id' => 21, 'episodennummer' => 5]);
    $this->legacyRow('struktur_15', ['rubriken_id' => 24, 'episodennummer' => 5]);
    importRedirects();

    $voy = ContentUrl::for(Episode::findByLegacy('stvcwebsite.episoden', 50));
    $tng = ContentUrl::for(Episode::findByLegacy('stvcwebsite.episoden', 60));

    expect($voy)->toBe('/serien/raumschiff-voyager/staffel-1/die-wolke')
        ->and(redirectTarget('/voyager/episodenguide/episode_5.php'))->toBe($voy)
        ->and(redirectTarget('/voyager/episodenguide/episode_5.stvc'))->toBe($voy)
        ->and(redirectTarget('/episoden/episode_5.php'))->toBe($voy)
        ->and(redirectTarget('/previews/episode_5.stvc'))->toBe($voy)
        ->and(redirectTarget('/previews/episode_5.html'))->toBe($voy)
        ->and(redirectTarget('/voyager/episodenbilder/episodenbilder_5.php'))->toBe($voy)
        ->and(redirectTarget('/serienguide/tng/episodenguide/episode_0.php'))->toBe($tng)
        ->and(redirectTarget('/tng/episoden/episode_0.php'))->toBe($tng)
        ->and(redirectTarget('/voyager/episodenguide/episode_6.php'))->toBeNull();
});

it('redirects promo video pages (indexed by row id) to their episode', function () {
    $this->legacyRow('rubriken', ['id' => 23, 'bereiche_id' => 6, 'titel' => 'Promos', 'ordnername' => 'promotionvideos', 'dateinamepraefix' => 'promo', 'serien_id' => 1]);
    $this->legacyRow('struktur_14', ['id' => 173, 'rubriken_id' => 23, 'episodennummer' => 5]);
    $this->legacyRow('struktur_14', ['id' => 251, 'rubriken_id' => 23, 'episodennummer' => 0]);
    importRedirects();

    expect(redirectTarget('/voyager/promotionvideos/promo_173.php'))->toBe(ContentUrl::for(Episode::findByLegacy('stvcwebsite.episoden', 50)))
        ->and(redirectTarget('/voyager/promotionvideos/promo_5.php'))->toBeNull()
        ->and(redirectTarget('/voyager/promotionvideos/promo_251.php'))->toBeNull();
});

it('redirects characters, archive pages and hand-written files', function () {
    $voy = Series::findByLegacy('stvcwebsite.serien', 1);
    $character = Character::factory()->create(['name' => 'Tuvok']);
    $character->series()->attach($voy);
    $character->assignLegacyId('stvcwebsite.struktur_7', 18);
    $this->legacyRow('struktur_7', ['id' => 18, 'rubriken_id' => 20]);

    $tech = ArchivePage::factory()->for(ArchiveSection::where('slug', 'technikcenter')->first(), 'section')->create(['title' => 'Warpantrieb']);
    $tech->assignLegacyId('stvcwebsite.struktur_5', 3);
    $this->legacyRow('struktur_5', ['id' => 3, 'rubriken_id' => 12]);

    $yearPage = ArchivePage::factory()->for(ArchiveSection::where('slug', 'jahresrueckblicke')->first(), 'section')->create(['title' => 'Trek 2000']);
    $yearPage->assignLegacyId('file', 'dossiers/jahresrueckblicke/trek2000/index.php');
    $imprint = ArchivePage::factory()->for(ArchiveSection::where('slug', 'stvc-geschichte')->first(), 'section')->create(['title' => 'Impressum']);
    $imprint->assignLegacyId('file', 'intern/impressum.php');

    importRedirects();

    expect(redirectTarget('/voyager/infos/infos_18.php'))->toBe('/serien/raumschiff-voyager/charaktere/tuvok')
        ->and(redirectTarget('/dossiers/technikcenter/technik_3.stvc'))->toBe('/archiv/technikcenter/warpantrieb')
        ->and(redirectTarget('/dossiers/jahresrueckblicke/trek2000/index.php'))->toBe(ContentUrl::for($yearPage))
        ->and(redirectTarget('/dossiers/jahresrueckblicke/trek2000/'))->toBe(ContentUrl::for($yearPage))
        ->and(redirectTarget('/intern/impressum.php'))->toBe(ContentUrl::for($imprint))
        ->and(redirectTarget('/intern/impressum.stvc'))->toBe(ContentUrl::for($imprint));
});

it('maps ressort and rubric overview urls', function () {
    importRedirects();

    expect(redirectTarget('/ressorts.stvc?ressortnummer=6'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/ressorts.php?ressortnummer=6'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/ressorts.stvc?ressortnummer=2'))->toBe('/magazin')
        ->and(redirectTarget('/ressorts.stvc?ressortnummer=4'))->toBe('/archiv')
        ->and(redirectTarget('/ressorts.stvc?ressortnummer=8'))->toBe('/serien')
        ->and(redirectTarget('/ressorts.stvc?ressortnummer=9'))->toBe('/community')
        ->and(redirectTarget('/ressorts.stvc?ressortnummer=11'))->toBe('/impressum')
        ->and(redirectTarget('/rubriken.stvc?rubriknummer=9'))->toBe('/magazin/news')
        ->and(redirectTarget('/rubriken.php?rubriknummer=9'))->toBe('/magazin/news')
        ->and(redirectTarget('/rubriken.stvc?rubriknummer=12'))->toBe('/archiv/technikcenter')
        ->and(redirectTarget('/rubriken.stvc?rubriknummer=21'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/rubriken.stvc?rubriknummer=43'))->toBe('/serien/das-naechste-jahrhundert')
        ->and(redirectTarget('/rubriken.stvc?rubriknummer=1'))->toBe('/magazin')
        ->and(redirectTarget('/index.stvc'))->toBe('/')
        ->and(redirectTarget('/index.php'))->toBe('/');
});

it('rewrites internal links inside imported bodies', function () {
    $target = importedNews();
    $other = importedNews(1040000000, [
        'title' => 'Verweise',
        'body' => '<p><a href="http://www.voyager-center.de/artikel/news/news_1037203414.stvc">alt</a> '
            .'<a href="newsanzeigen.php?id&#61;1037203414">relativ</a> '
            .'<a href="../episoden/episode_5.php">Episode</a> '
            .'<a href="https://stvc.de/Voyager/EpisodenGuide/episode_5.php#oben">neu</a> '
            .'<a href="http://www.amazon.de/exec/obidos/ASIN/B00008DI0P">fremd</a> '
            .'<a href="/gibtesnicht.php">unbekannt</a></p>',
    ]);
    $this->legacyRow('struktur_3', ['rubriken_id' => 21, 'episodennummer' => 5]);
    $episode = Episode::findByLegacy('stvcwebsite.episoden', 50);
    $episode->update(['critique' => '<p>Siehe <a href="http://voyagercenter.de/artikel/news/news_1037203414.php">News</a></p>']);

    importRedirects();

    $news = ContentUrl::for($target);
    $episodeUrl = ContentUrl::for($episode);
    $body = $other->fresh()->body;

    expect(substr_count($body, 'href="'.$news.'"'))->toBe(2)
        ->and(substr_count($body, 'href="'.$episodeUrl.'"'))->toBe(2)
        ->and($body)->toContain('href="http://www.amazon.de/exec/obidos/ASIN/B00008DI0P"')
        ->and($body)->toContain('href="/gibtesnicht.php"')
        ->and($episode->fresh()->critique)->toContain('href="'.$news.'"');
});

it('creates only 301 redirects and is idempotent', function () {
    importedNews(attributes: ['body' => '<p><a href="/artikel/news/news_1037203414.php">x</a></p>']);
    $this->legacyRow('struktur_3', ['rubriken_id' => 21, 'episodennummer' => 5]);

    $first = importRedirects();
    $count = Redirect::count();
    $redirects = Redirect::orderBy('id')->get(['from_path', 'to_url'])->toArray();
    $body = Article::first()->body;
    $updatedAt = Article::first()->updated_at;

    $this->travel(1)->minutes();
    $second = importRedirects();

    expect($count)->toBeGreaterThan(20)
        ->and($first['counts']['redirects']['created'])->toBe($count)
        ->and(Redirect::count())->toBe($count)
        ->and(Redirect::whereNot('status_code', 301)->count())->toBe(0)
        ->and(Redirect::orderBy('id')->get(['from_path', 'to_url'])->toArray())->toBe($redirects)
        ->and($second['counts']['redirects']['created'])->toBe(0)
        ->and($second['counts']['redirects']['updated'])->toBe(0)
        ->and(Article::first()->body)->toBe($body)
        ->and(Article::first()->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('skips records without imported target and keeps the first target on path collisions', function () {
    $this->legacyRow('struktur_17', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'titel' => 'Ohne Import', 'erstellungsdatum' => 1111111111]);
    $news = importedNews();
    $this->legacyRow('struktur_17', ['id' => 999, 'rubriken_id' => 9, 'unterteilung_id' => 1, 'titel' => 'Doppelt', 'erstellungsdatum' => 1037203414]);
    $twin = Article::factory()->news()->published('2002-11-15')->create(['title' => 'Zwilling']);
    $twin->assignLegacyId('stvcwebsite.struktur_17', 999);

    $report = importRedirects();

    expect(redirectTarget('/artikel/news/news_1111111111.php'))->toBeNull()
        ->and(redirectTarget('/artikel/news/news_1037203414.php'))->toBe(ContentUrl::for($news))
        ->and(collect($report['warnings'])->pluck('legacy_ref')->all())->toContain('struktur_17:999');
});

// Probelauf (Task 12): 6 Links "newsanzeigen.php?id=…&sitzungsid=…" blieben unaufgeloest.
it('ignores the sitzungsid parameter when rewriting links', function () {
    $target = importedNews();
    $other = importedNews(1040000000, [
        'title' => 'Mit Sitzung',
        'body' => '<p><a href="newsanzeigen.php?id&#61;1037203414&amp;sitzungsid&#61;0a1b2c3d">alt</a> '
            .'<a href="http://www.voyager-center.de/newssystem/newsanzeigen.stvc?sitzungsid=x&id=1037203414">abs</a></p>',
    ]);

    importRedirects();

    expect(substr_count($other->fresh()->body, 'href="'.ContentUrl::for($target).'"'))->toBe(2);
});

// Probelauf (Task 12): Kurz-URLs aus der alten .htaccess und Rubrik 50 (tng/sounds).
it('redirects the old htaccess aliases and rubric 50', function () {
    $this->legacyRow('rubriken', ['id' => 50, 'bereiche_id' => 8, 'titel' => 'Sounds', 'ordnername' => 'tng/sounds', 'dateinamepraefix' => 'sounds']);
    importRedirects();

    expect(redirectTarget('/quoten.php'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/Quoten.stvc'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/promos.php'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/promos.stvc'))->toBe('/serien/raumschiff-voyager')
        ->and(redirectTarget('/enterprise/quoten.php'))->toBe('/serien')
        ->and(redirectTarget('/tng/'))->toBe('/serien')
        ->and(redirectTarget('/rubriken.stvc?rubriknummer=50'))->toBe('/serien/das-naechste-jahrhundert');
});

// Probelauf (Task 12): eine fehlende Relation (TypeError in ContentUrl) brach den ganzen Lauf ab.
it('warns instead of aborting when a target misses a relation', function () {
    $page = ArchivePage::factory()->for(ArchiveSection::where('slug', 'technikcenter')->first(), 'section')->create(['title' => 'Ohne Section']);
    $page->assignLegacyId('file', 'dossiers/technikcenter/ohne.php');
    Schema::withoutForeignKeyConstraints(fn () => DB::table('archive_pages')->where('id', $page->id)->update(['archive_section_id' => 999999]));
    $news = importedNews();

    $report = importRedirects();

    expect(redirectTarget('/artikel/news/news_1037203414.php'))->toBe(ContentUrl::for($news))
        ->and(redirectTarget('/dossiers/technikcenter/ohne.php'))->toBeNull()
        ->and(collect($report['warnings'])->pluck('legacy_ref')->all())->toContain('file:dossiers/technikcenter/ohne.php');
});

// Probelauf (Task 12): die Linkzahl stand als 1'145 Skip-Eintraege "link_rewritten" im Bericht.
it('reports the rewritten link count as a metric, not as skips', function () {
    importedNews();
    importedNews(1040000000, ['title' => 'Verweise', 'body' => '<p><a href="/artikel/news/news_1037203414.php">a</a> <a href="/artikel/news/news_1037203414.stvc">b</a></p>']);

    $report = importRedirects();

    expect($report['metrics']['redirect_links']['links_rewritten'])->toBe(2)
        ->and($report['counts']['redirect_links']['updated'])->toBe(1)
        ->and($report['counts']['redirect_links']['skipped'])->toBe(0)
        ->and(collect($report['skip_reasons'])->where('reason', 'link_rewritten')->all())->toBe([]);
});
