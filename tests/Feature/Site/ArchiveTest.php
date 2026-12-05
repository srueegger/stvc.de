<?php

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function archiveTestPdf(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".str_repeat('x', 120 * 1024)
        ."\n%%EOF");
}

beforeEach(function () {
    Storage::fake('public');
});

it('lists sections with published page counts', function () {
    $second = ArchiveSection::factory()->create(['title' => 'Zweiter Bereich', 'sort' => 2]);
    $first = ArchiveSection::factory()->create(['title' => 'Erster Bereich', 'sort' => 1, 'description' => "Zeile eins\nZeile zwei"]);
    ArchivePage::factory()->for($first, 'section')->published()->count(2)->create();
    ArchivePage::factory()->for($first, 'section')->draft()->create();
    ArchivePage::factory()->for($first, 'section')->published(now()->addDay()->toDateTimeString())->create();
    ArchivePage::factory()->for($second, 'section')->published()->create();

    $this->get('/archiv')->assertOk()
        ->assertSeeInOrder(['Erster Bereich', 'Zeile eins<br />', 'Zeile zwei', '2 Seiten', 'Zweiter Bereich', '1 Seite'], false)
        ->assertSee('href="/archiv/erster-bereich"', false);
});

it('paginates a section and 404s beyond the last page', function () {
    config(['stvc.per_page.archive' => 2]);
    $section = ArchiveSection::factory()->create();
    foreach (['C', 'A', 'B', 'D', 'E'] as $title) {
        ArchivePage::factory()->for($section, 'section')->published()->create(['title' => "Seite {$title}", 'sort' => 1]);
    }
    ArchivePage::factory()->for($section, 'section')->draft()->create(['title' => 'Entwurf X']);
    ArchivePage::factory()->for($section, 'section')->published()->create(['title' => 'Vorn', 'sort' => 0]);

    $this->get(ContentUrl::for($section))->assertOk()
        ->assertSeeInOrder(['Vorn', 'Seite A'])->assertDontSee('Seite B')->assertDontSee('Entwurf X');
    $this->get(ContentUrl::for($section).'?page=2')->assertOk()->assertSeeInOrder(['Seite B', 'Seite C']);
    $this->get(ContentUrl::for($section).'?page=4')->assertNotFound();
    $this->get(ContentUrl::for($section).'?page=99999')->assertNotFound();
});

it('shows a page with attachments', function () {
    $section = ArchiveSection::factory()->create(['title' => 'Jahre']);
    $page = ArchivePage::factory()->for($section, 'section')->published()->create([
        'title' => 'Rueckblick 2001',
        'body' => '<p>Ein <strong>Text</strong>.</p>',
    ]);
    $page->addMedia(archiveTestPdf('rueckblick.pdf'))->toMediaCollection('attachments');
    $page->addMedia(UploadedFile::fake()->image('foto.jpg', 200, 100))->withCustomProperties(['caption' => 'Ein Foto'])->toMediaCollection('gallery');
    $media = $page->getFirstMedia('attachments');

    $this->get(ContentUrl::for($page))->assertOk()
        ->assertSee('Ein <strong>Text</strong>.', false)
        ->assertSee('rueckblick.pdf')
        ->assertSee('PDF-Dokument')
        ->assertSee('120', false)
        ->assertSee('href="'.$media->getUrl().'"', false)
        ->assertSee('download="rueckblick.pdf"', false)
        ->assertSee('Ein Foto')
        ->assertSee('href="/archiv/jahre"', false);
});

it('404s unpublished pages and pages of another section', function () {
    $section = ArchiveSection::factory()->create(['slug' => 'eins']);
    $other = ArchiveSection::factory()->create(['slug' => 'zwei']);
    $draft = ArchivePage::factory()->for($section, 'section')->draft()->create();
    $future = ArchivePage::factory()->for($section, 'section')->published(now()->addDay()->toDateTimeString())->create();
    $live = ArchivePage::factory()->for($section, 'section')->published()->create();

    $this->get(ContentUrl::for($draft))->assertNotFound();
    $this->get(ContentUrl::for($future))->assertNotFound();
    $this->get('/archiv/zwei/'.$live->slug)->assertNotFound();
    $this->get('/archiv/gibt-es-nicht')->assertNotFound();
    $this->get('/archiv/gibt-es-nicht/'.$live->slug)->assertNotFound();
    $this->get(ContentUrl::for($live))->assertOk();
    expect($other->exists)->toBeTrue();
});

it('escapes plain text', function () {
    $section = ArchiveSection::factory()->create(['title' => xss(), 'description' => xss()]);
    $page = ArchivePage::factory()->for($section, 'section')->published()->create(['title' => xss()]);
    $page->addMedia(archiveTestPdf('a"b<i>.pdf'))->toMediaCollection('attachments');

    assertEscaped($this->get('/archiv'));
    assertEscaped($this->get(ContentUrl::for($section)));
    $response = $this->get(ContentUrl::for($page))->assertOk();
    assertEscaped($response);
    $response->assertDontSee('<i>.pdf', false);
});

it('shows an empty state', function () {
    $this->get('/archiv')->assertOk()->assertSee('Das Archiv ist noch leer.');

    $section = ArchiveSection::factory()->create();
    ArchivePage::factory()->for($section, 'section')->draft()->create();

    $this->get(ContentUrl::for($section))->assertOk()->assertSee('In diesem Bereich gibt es noch keine Seiten.');
});

it('does not run n+1 queries', function () {
    $section = ArchiveSection::factory()->create();
    ArchivePage::factory()->for($section, 'section')->published()->create();

    assertQueryCountStable('/archiv', function () {
        $s = ArchiveSection::factory()->create();
        ArchivePage::factory()->for($s, 'section')->published()->count(2)->create();
    });
    assertQueryCountStable(ContentUrl::for($section), fn () => ArchivePage::factory()->for($section, 'section')->published()->count(3)->create());

    $page = ArchivePage::factory()->for($section, 'section')->published()->create();
    $page->addMedia(archiveTestPdf('a.pdf'))->toMediaCollection('attachments');
    assertQueryCountStable(ContentUrl::for($page), function () use ($page) {
        $page->addMedia(archiveTestPdf('b.pdf'))->toMediaCollection('attachments');
        $page->addMedia(UploadedFile::fake()->image('c.jpg', 50, 50))->toMediaCollection('gallery');
    });
});
