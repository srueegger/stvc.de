<?php

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;

function archiveBrowserPdf(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".str_repeat('x', 120 * 1024)."\n%%EOF");
}

it('is accessible', function () {
    $section = ArchiveSection::factory()->create(['title' => 'Technikcenter']);
    $page = ArchivePage::factory()->for($section, 'section')->published()->create(['title' => 'Warpantrieb']);
    $page->addMedia(archiveBrowserPdf('rueckblick.pdf'))->toMediaCollection('attachments');

    assertAccessible('/archiv');
    assertAccessible(ContentUrl::for($section));
    assertAccessible(ContentUrl::for($page));
});
