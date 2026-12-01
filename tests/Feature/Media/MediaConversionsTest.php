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

it('accepts gif images', function () {
    $episode = Episode::factory()->create();
    $media = $episode->addMedia(UploadedFile::fake()->image('anim.gif', 800, 600))->toMediaCollection('gallery');
    expect($media->mime_type)->toBe('image/gif');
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
