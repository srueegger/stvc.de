<?php

use App\Filament\Resources\Episodes\Pages\EditEpisode;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\User;
use App\Support\HtmlSanitizer;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

it('keeps the allowed markup', function () {
    $html = '<h2>Titel</h2><h3>Unter</h3><h4>Klein</h4><p><strong>fett</strong> <b>b</b> <em>kursiv</em> <i>i</i><br></p>'
        .'<ul><li>eins</li></ul><ol><li>zwei</li></ol><blockquote><p>Zitat</p></blockquote>'
        .'<p><a href="https://www.startrek.com">extern</a> <a href="/magazin">intern</a> <a href="mailto:redaktion@example.org">Mail</a></p>';

    $clean = HtmlSanitizer::clean($html);

    foreach (['<h2>', '<h3>', '<h4>', '<strong>', '<b>', '<em>', '<i>', '<br', '<ul>', '<ol>', '<li>', '<blockquote>',
        'href="https://www.startrek.com"', 'href="/magazin"', 'href="mailto:redaktion'] as $fragment) { // @ is encoded as &#64;
        expect($clean)->toContain($fragment);
    }
});

it('removes scripts, event handlers, styles and disallowed elements', function () {
    $clean = HtmlSanitizer::clean(
        '<p onclick="evil()" style="color:red" class="x">Text</p><script>alert(1)</script><style>p{}</style>'
        .'<iframe src="https://evil.example"></iframe><h1>Gross</h1><h5>Winzig</h5><table><tr><td>Zelle</td></tr></table>'
    );

    expect($clean)
        ->not->toContain('<script')->not->toContain('alert(1)')
        ->not->toContain('onclick')->not->toContain('style')->not->toContain('class=')
        ->not->toContain('<iframe')->not->toContain('<h1')->not->toContain('<h5')->not->toContain('<table')
        ->toContain('<p>Text</p>')->toContain('Gross')->toContain('Zelle');
});

it('drops javascript and data links', function () {
    $clean = HtmlSanitizer::clean('<a href="javascript:alert(1)">a</a><a href="data:text/html,x">b</a>');

    expect($clean)->not->toContain('javascript:')->not->toContain('data:');
});

it('only allows images from own media URLs or relative paths', function () {
    $own = rtrim(config('app.url'), '/').'/storage/1/bild.jpg';

    $clean = HtmlSanitizer::clean(
        '<img src="'.$own.'" alt="eigen"><img src="/storage/2/rel.jpg" alt="relativ">'
        .'<img src="https://tracker.example.com/pixel.gif" alt="fremd"><img src="data:image/png;base64,AAAA" alt="daten">'
    );

    expect($clean)
        ->toContain('src="'.$own.'"')
        ->toContain('src="/storage/2/rel.jpg"')
        ->toContain('alt="eigen"')
        ->not->toContain('tracker.example.com')
        ->not->toContain('data:image');
});

it('does not truncate long texts', function () {
    $html = str_repeat('<p>'.str_repeat('Warp ', 200).'</p>', 50);

    expect(mb_strlen(HtmlSanitizer::clean($html)))->toBeGreaterThan(50000);
});

it('is idempotent and keeps umlauts', function () {
    $once = HtmlSanitizer::clean('<p>Grüße an die Föderation &amp; Co.</p>');

    expect(HtmlSanitizer::clean($once))->toBe($once)
        ->and($once)->toContain('Grüße');
});

it('sanitizes every rich-text attribute on the model', function (Closure $make, string $attribute) {
    $model = $make();
    $model->{$attribute} = '<p>ok</p><script>alert(1)</script>';
    $model->save();

    expect($model->fresh()->{$attribute})->toBe('<p>ok</p>');
})->with([
    'article body' => [fn () => Article::factory()->create(), 'body'],
    'archive page body' => [fn () => ArchivePage::factory()->create(), 'body'],
    'episode content' => [fn () => Episode::factory()->create(), 'content'],
    'episode critique' => [fn () => Episode::factory()->create(), 'critique'],
    'episode verdict' => [fn () => Episode::factory()->create(), 'verdict'],
    'character biography' => [fn () => Character::factory()->create(), 'biography_character'],
    'actor biography' => [fn () => Character::factory()->create(), 'biography_actor'],
    'series description' => [fn () => Series::factory()->create(), 'description'],
    'season description' => [fn () => Season::factory()->create(), 'description'],
    'article series description' => [fn () => ArticleSeries::factory()->create(), 'description'],
    'author bio' => [fn () => Author::factory()->create(), 'bio'],
]);

it('keeps null rich-text attributes null', function () {
    $article = Article::factory()->create(['body' => null]);

    expect($article->fresh()->body)->toBeNull();
});

it('sanitizes on mass assignment (imports)', function () {
    $article = Article::factory()->create(['body' => '<p>import</p><img src="x" onerror="alert(1)">']);

    expect($article->fresh()->body)->not->toContain('onerror');
});

it('sanitizes rich text saved through an existing Filament form', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->create();

    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])
        ->fillForm(['critique' => '<p>Gut</p><img src="https://evil.example/x.gif">'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($episode->fresh()->critique)->not->toContain('evil.example')->toContain('Gut');
});
