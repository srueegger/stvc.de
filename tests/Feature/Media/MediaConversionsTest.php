<?php

use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Series;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;

beforeEach(fn () => Storage::fake('public'));

it('generates thumb, card and hero webp conversions for a cover', function () {
    $episode = Episode::factory()->create();
    $media = $episode->addMedia(UploadedFile::fake()->image('a.jpg', 2000, 1000))->toMediaCollection('cover');
    $media = $media->fresh();

    foreach (['thumb' => 320, 'card' => 640, 'hero' => 1600] as $name => $width) {
        expect($media->hasGeneratedConversion($name))->toBeTrue();
        $path = $media->getPath($name);
        expect($path)->toEndWith('.webp');
        [$w] = getimagesize($path);
        expect($w)->toBe($width);
    }
});

it('keeps only one cover file', function () {
    $episode = Episode::factory()->create();
    $episode->addMedia(UploadedFile::fake()->image('a.jpg', 800, 600))->toMediaCollection('cover');
    $episode->addMedia(UploadedFile::fake()->image('b.jpg', 800, 600))->toMediaCollection('cover');
    expect($episode->fresh()->getMedia('cover'))->toHaveCount(1);
});

it('rejects an executable in the gallery', function () {
    $episode = Episode::factory()->create();
    $episode->addMedia(UploadedFile::fake()->createWithContent('virus.exe', "MZ\x90\x00\x03\x00\x00\x00"))->toMediaCollection('gallery');
})->throws(FileUnacceptableForCollection::class);

it('accepts gif images without webp conversions so animations survive', function () {
    $episode = Episode::factory()->create();
    $media = $episode->addMedia(UploadedFile::fake()->image('anim.gif', 800, 600))->toMediaCollection('gallery');
    $media = $media->fresh();

    expect($media->mime_type)->toBe('image/gif')
        ->and($media->generated_conversions)->toBe([])
        ->and($media->getUrl())->toEndWith('.gif');
});

it('accepts pdf and zip attachments on archive pages', function () {
    $page = ArchivePage::factory()->create();
    $files = [
        'a.pdf' => "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF",
        'b.zip' => "PK\x05\x06".str_repeat("\0", 18),
    ];
    foreach ($files as $name => $content) {
        $page->addMedia(UploadedFile::fake()->createWithContent($name, $content))->toMediaCollection('attachments');
    }
    expect($page->fresh()->getMedia('attachments'))->toHaveCount(2);
});

it('rejects images as attachments', function () {
    ArchivePage::factory()->create()->addMedia(UploadedFile::fake()->image('a.jpg'))->toMediaCollection('attachments');
})->throws(FileUnacceptableForCollection::class);

it('registers the expected collections per model', function (string $class, array $expected) {
    $model = $class::factory()->create();
    $model->registerMediaCollections();
    expect($model->getRegisteredMediaCollections()->pluck('name')->sort()->values()->all())->toBe($expected);
})->with([
    [Series::class, ['cover', 'gallery']],
    [Episode::class, ['cover', 'gallery']],
    [Character::class, ['cover', 'gallery']],
    [ArchivePage::class, ['attachments', 'cover', 'gallery']],
    [Article::class, ['cover']],
    [Author::class, ['cover']],
]);

it('accepts large attachments up to the configured limit', function () {
    $content = "%PDF-1.4\n".str_repeat('0', 12 * 1024 * 1024)."\n%%EOF";
    $page = ArchivePage::factory()->create();
    $page->addMedia(UploadedFile::fake()->createWithContent('big.pdf', $content))->toMediaCollection('attachments');
    expect($page->fresh()->getMedia('attachments'))->toHaveCount(1);
});

it('accepts png and webp images in the gallery', function () {
    $episode = Episode::factory()->create();
    $png = $episode->addMedia(UploadedFile::fake()->image('a.png', 800, 600))->toMediaCollection('gallery');
    $webp = $episode->addMedia(UploadedFile::fake()->image('a.webp', 800, 600))->toMediaCollection('gallery');
    expect([$png->mime_type, $webp->mime_type])->toBe(['image/png', 'image/webp']);
});

it('accepts docx attachments', function () {
    $zip = new ZipArchive;
    $tmp = tempnam(sys_get_temp_dir(), 'docx');
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('word/document.xml', '<w:document/>');
    $zip->close();
    $page = ArchivePage::factory()->create();
    $page->addMedia(UploadedFile::fake()->createWithContent('a.docx', file_get_contents($tmp)))->toMediaCollection('attachments');
    unlink($tmp);
    expect($page->fresh()->getMedia('attachments'))->toHaveCount(1);
});
