<?php

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Author;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('public');
    config(['stvc.per_page.author' => 1, 'stvc.per_page.archive' => 1, 'stvc.per_page.gallery' => 1]);
});

/**
 * Die drei Listen mit eigener Seiten-Pagination, je mit $pages Einträgen.
 *
 * @return array{author: string, archive: string, gallery: string}
 */
function paginationSeedLists(int $pages): array
{
    $author = Author::factory()->publicProfile()->create();
    foreach (range(1, $pages) as $i) {
        Article::factory()->published(now()->subDays($i)->toDateTimeString())->create()->authors()->attach($author);
    }

    $section = ArchiveSection::factory()->create();
    ArchivePage::factory()->count($pages)->for($section, 'section')->published()->create();

    $series = Series::factory()->create();
    foreach (range(1, $pages) as $i) {
        $series->addMedia(UploadedFile::fake()->image("bild-{$i}.jpg", 20, 10))->toMediaCollection('gallery');
    }

    return [
        'author' => ContentUrl::for($author),
        'archive' => ContentUrl::for($section),
        'gallery' => ContentUrl::seriesGallery($series),
    ];
}

/** @return list<string> hrefs inside the page navigation */
function paginationLinks(TestResponse $response): array
{
    preg_match('#<nav aria-label="Seitennavigation".*?</nav>#s', $response->getContent(), $nav);
    preg_match_all('#href="([^"]+)"#', $nav[0] ?? '', $links);

    return array_map(fn (string $href) => html_entity_decode($href), $links[1]);
}

it('builds page links from the configured domain, not the host header', function (string $list) {
    $path = paginationSeedLists(3)[$list];

    $response = $this->withHeader('Host', 'evil.example')->get('http://evil.example'.$path)->assertOk();
    $links = paginationLinks($response);

    expect($links)->not->toBeEmpty()
        ->and($links)->toContain(rtrim(config('app.url'), '/').$path.'?page=2')
        ->and(implode(' ', $links))->not->toContain('evil.example');
})->with(['author', 'archive', 'gallery']);

it('shows a short page window with one page on each side', function (string $list) {
    $path = paginationSeedLists(12)[$list];

    $links = paginationLinks($this->get($path.'?page=6')->assertOk());
    $pages = collect($links)->map(fn (string $href) => (int) (parse_url($href, PHP_URL_QUERY) ? explode('=', parse_url($href, PHP_URL_QUERY))[1] : 1))->unique()->sort()->values()->all();

    // Seite 6: Ränder 1, 2 und 11, 12, dazu je eine Nachbarseite 5 und 7.
    expect($pages)->toBe([1, 2, 5, 7, 11, 12]);
})->with(['author', 'archive', 'gallery']);
