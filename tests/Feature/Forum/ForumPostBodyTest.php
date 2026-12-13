<?php

use App\Models\ForumPost;

it('sanitizes the body on create', function () {
    $post = ForumPost::factory()->create(['body' => '<script>x</script>ok']);

    expect($post->body)->toBe('ok')
        ->and($post->fresh()->body)->toBe('ok');
});

it('stores emojis unchanged', function () {
    $html = '<p>Hallo 🖖🏽 👨‍🚀</p>';
    $post = ForumPost::factory()->create(['body' => $html]);

    expect($post->fresh()->body)->toBe($html);
});

it('keeps smiley codes of new posts as text', function () {
    expect(ForumPost::factory()->create(['body' => '<p>:lol</p>'])->fresh()->body)->toBe('<p>:lol</p>');
});
