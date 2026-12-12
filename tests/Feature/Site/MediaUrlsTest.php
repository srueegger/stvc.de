<?php

use App\Models\Article;
use App\Support\MediaUrls;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

it('uses generated conversions with srcset', function () {
    $media = Article::factory()->create()
        ->addMedia(UploadedFile::fake()->image('a.jpg', 2000, 1000))->toMediaCollection('cover')->fresh();

    expect(MediaUrls::src($media))->toEndWith('-card.webp')
        ->and(MediaUrls::src($media, 'hero'))->toEndWith('-hero.webp')
        ->and(MediaUrls::srcset($media))
        ->toContain('-thumb.webp 320w')
        ->toContain('-card.webp 640w')
        ->toContain('-hero.webp 1600w');
});

it('falls back to the original for gifs', function () {
    $media = Article::factory()->create()
        ->addMedia(UploadedFile::fake()->image('anim.gif', 800, 600))->toMediaCollection('cover')->fresh();

    expect(MediaUrls::src($media))->toBe($media->getUrl())
        ->and(MediaUrls::srcset($media))->toBeNull();
});

it('falls back to the original while conversions are pending', function () {
    $media = Article::factory()->create()
        ->addMedia(UploadedFile::fake()->image('a.jpg', 2000, 1000))->toMediaCollection('cover')->fresh();
    $media->generated_conversions = [];
    $media->save();
    $media = $media->fresh();

    expect(MediaUrls::src($media))->toBe($media->getUrl())
        ->and(MediaUrls::srcset($media))->toBeNull();
});

it('takes alt text from the caption, else the fallback', function () {
    $article = Article::factory()->create();
    $with = $article->addMedia(UploadedFile::fake()->image('a.jpg'))
        ->withCustomProperties(['caption' => 'Janeway auf der Brücke'])->toMediaCollection('cover');
    $without = Article::factory()->create()->addMedia(UploadedFile::fake()->image('b.jpg'))->toMediaCollection('cover');

    expect(MediaUrls::alt($with, 'Titel'))->toBe('Janeway auf der Brücke')
        ->and(MediaUrls::alt($without, 'Titel'))->toBe('Titel');
});

it('renders a cover image with caption alt text and lazy loading', function () {
    $article = Article::factory()->create();
    $article->addMedia(UploadedFile::fake()->image('a.jpg', 2000, 1000))
        ->withCustomProperties(['caption' => 'Brücke & Crew'])->toMediaCollection('cover');

    $html = Blade::render('<x-media.cover :model="$m" label="Titel" sizes="100vw" />', ['m' => $article->fresh()->load('media')]);

    expect($html)->toContain('<img')
        ->toContain('alt="Brücke &amp; Crew"')
        ->toContain('loading="lazy"')
        ->toContain('decoding="async"')
        ->toContain('sizes="100vw"')
        ->toContain('640w')
        ->not->toContain('media-placeholder');
});
