<?php

use App\Models\Article;
use App\Models\Author;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;

it('has an accessible author page', function () {
    $author = Author::factory()->publicProfile()->create(['bio' => '<p>Biografie mit <a href="https://example.org">Link</a></p>']);
    $author->addMedia(UploadedFile::fake()->image('cover.jpg', 400, 400))->toMediaCollection('cover');
    Article::factory()->published(now()->subDay()->toDateTimeString())->create()->authors()->attach($author);

    assertAccessible(ContentUrl::for($author));
});

it('has an accessible team page', function () {
    Author::factory()->publicProfile()->create(['name' => 'Anna Ab', 'bio' => '<p>Kurzbio</p>']);
    Author::factory()->publicProfile()->count(2)->create();

    assertAccessible('/team');
});

it('has an accessible empty team page', function () {
    assertAccessible('/team');
});
