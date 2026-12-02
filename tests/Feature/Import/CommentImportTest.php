<?php

use App\Models\Article;
use App\Models\Character;
use App\Models\Comment;
use App\Models\Episode;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);

    $this->legacyRow('serien', ['id' => 1, 'titel' => 'Raumschiff Voyager']);
    $this->legacyRow('serien', ['id' => 5, 'titel' => 'Enterprise']);
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Erika', 'nachname' => 'Beispiel']);
    $this->legacyRow('rubriken_unterteilungen', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'titel' => 'Star Trek']);
    $this->legacyRow('episoden', ['id' => 11, 'serien_id' => 5, 'staffelnummer' => 1, 'episodennummer' => 2, 'titel' => 'Ruhe']);
    $this->legacyRow('episoden', ['id' => 12, 'serien_id' => 1, 'staffelnummer' => 1, 'episodennummer' => 7, 'titel' => 'Der Fuersorger']);
});

function commentNews(int $index = 1051783200): int
{
    return test()->legacyRow('struktur_17', [
        'rubriken_id' => 9, 'unterteilung_id' => 1, 'schlagtitel' => 'Neu', 'titel' => 'Eine Meldung',
        'einleitung' => 'Kurz', 'inhalt' => '<p>Text</p>', 'quellenauswahl' => 0,
        'erstellungsdatum' => $index, 'redakteur_id' => 3, 'aufrufe' => 1, 'aktiv' => '1',
    ]);
}

function legacyComment(array $values = []): int
{
    return test()->legacyRow('artikelkommentare', $values + [
        'rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1051783200,
        'benutzername' => 'Tester', 'kommentar' => 'Schoen', 'angemeldet' => '0', 'erstellungsdatum' => 1060000000,
    ]);
}

/**
 * Runs the prerequisite importers and the comments importer.
 *
 * @return array<string, string> warning messages by legacy ref
 */
function importComments(): array
{
    runImport('authors', 'series', 'episodes', 'characters', 'articles', 'reviews')->assertSuccessful();

    $path = storage_path('framework/testing/comment-import.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => ['comments'], '--report' => $path])->assertSuccessful();

    return collect(json_decode(file_get_contents($path), true)['warnings'])->pluck('message', 'legacy_ref')->all();
}

it('attaches a news comment to its article as hidden imported comment with the legacy date', function () {
    $newsId = commentNews();
    $id = legacyComment();
    importComments();

    $article = Article::findByLegacy('stvcwebsite.struktur_17', $newsId);
    $comment = Comment::findByLegacy('stvcwebsite.artikelkommentare', $id);

    expect($comment->commentable_type)->toBe($article->getMorphClass())
        ->and($comment->commentable_id)->toBe($article->id)
        ->and($comment->legacy_nickname)->toBe('Tester')
        ->and($comment->body)->toBe('Schoen')
        ->and($comment->is_imported)->toBeTrue()
        ->and($comment->is_hidden)->toBeFalse()
        ->and($comment->user_id)->toBeNull()
        ->and($comment->created_at->timestamp)->toBe(1060000000)
        ->and(Comment::visible()->count())->toBe(0);
});

it('never takes over e-mail or ip and strips e-mail addresses typed into text', function () {
    commentNews();
    $id = legacyComment([
        'benutzername' => 'a@b.de', 'kommentar' => 'Schreibt mir: max@example.org oder x.y@mail.example.com bitte',
        'email' => 'geheim@example.net', 'ip' => '10.1.2.3',
    ]);
    $warnings = importComments();

    $comment = Comment::findByLegacy('stvcwebsite.artikelkommentare', $id);
    $json = json_encode($comment->getAttributes());

    expect($comment->body)->toBe('Schreibt mir: oder bitte')
        ->and($comment->legacy_nickname)->toBeNull()
        ->and($json)->not->toContain('@')->not->toContain('geheim')->not->toContain('10.1.2.3')
        ->and($warnings["artikelkommentare:{$id}"])->toContain('E-Mail');
});

it('attaches comments of focus, reviews, characters and episodes to the right target', function () {
    $this->legacyRow('struktur_5', ['id' => 73, 'rubriken_id' => 5, 'titel' => 'Fokus', 'inhalt' => '<p>x</p>', 'erstellungsdatum' => 1000000000, 'redakteur_id' => 3, 'aktiv' => '1']);
    $this->legacyRow('struktur_4', ['id' => 4, 'titel' => 'Film', 'inhalt' => '<p>x</p>', 'erstellungsdatum' => 1000000000, 'redakteur_id' => 3, 'aktiv' => '1', 'note' => 10]);
    $this->legacyRow('struktur_7', ['id' => 22, 'rubriken_id' => 20, 'charaktername' => 'Janeway', 'erstellungsdatum' => 1000000000, 'aktiv' => '1']);

    $focus = legacyComment(['rubriken_id' => 5, 'artikelindex' => 73]);
    $film = legacyComment(['rubriken_id' => 8, 'artikelindex' => 4]);
    $character = legacyComment(['rubriken_id' => 20, 'artikelindex' => 22]);
    $episode = legacyComment(['rubriken_id' => 29, 'artikelindex' => 2]);
    importComments();

    $find = fn (int $id) => Comment::findByLegacy('stvcwebsite.artikelkommentare', $id)->commentable;

    expect($find($focus))->toBeInstanceOf(Article::class)
        ->and($find($focus)->legacyIds()->where('source', 'stvcwebsite.struktur_5')->value('legacy_id'))->toBe('73')
        ->and($find($film)->legacyIds()->where('source', 'stvcwebsite.struktur_4')->value('legacy_id'))->toBe('4')
        ->and($find($character))->toBeInstanceOf(Character::class)
        ->and($find($episode))->toBeInstanceOf(Episode::class)
        ->and($find($episode)->legacyIds()->where('source', 'stvcwebsite.episoden')->value('legacy_id'))->toBe('11');
});

it('falls back to the focus article for rubric 20 when no character matches', function () {
    $this->legacyRow('struktur_5', ['id' => 85, 'rubriken_id' => 20, 'titel' => 'Fokus', 'inhalt' => '<p>x</p>', 'erstellungsdatum' => 1000000000, 'redakteur_id' => 3, 'aktiv' => '1']);
    $id = legacyComment(['rubriken_id' => 20, 'artikelindex' => 85]);
    importComments();

    expect(Comment::findByLegacy('stvcwebsite.artikelkommentare', $id)->commentable)->toBeInstanceOf(Article::class);
});

it('skips a comment without target and warns', function () {
    commentNews();
    $id = legacyComment(['artikelindex' => 999]);
    $warnings = importComments();

    expect(Comment::count())->toBe(0)
        ->and($warnings["artikelkommentare:{$id}"])->toContain('target_missing');
});

it('skips comments without text', function () {
    commentNews();
    legacyComment(['kommentar' => '']);
    legacyComment(['kommentar' => 'x@y.de']);
    importComments();

    expect(Comment::count())->toBe(0);
});

it('does not import media captions as comments by default', function () {
    commentNews();
    $this->legacyRow('mediakommentare', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1051783200, 'medianummer' => 0, 'kommentar' => 'Bildtext']);
    importComments();

    expect(Comment::count())->toBe(0);
});

it('imports media comments of news and episodes as guest comments when enabled', function () {
    config(['stvc-import.import_media_comments' => true]);
    $newsId = commentNews();
    $this->legacyRow('mediakommentare', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 1051783200, 'medianummer' => 0, 'kommentar' => 'Bildtext']);
    $this->legacyRow('mediakommentare', ['rubriken_id' => 23, 'unterteilung_id' => 1, 'artikelindex' => 7, 'medianummer' => 0, 'kommentar' => 'Promo']);
    $this->legacyRow('mediakommentare', ['rubriken_id' => 9, 'unterteilung_id' => 1, 'artikelindex' => 555, 'medianummer' => 0, 'kommentar' => 'Verwaist']);
    importComments();

    $article = Article::findByLegacy('stvcwebsite.struktur_17', $newsId);
    $comments = Comment::where('commentable_type', $article->getMorphClass())->get();
    $episodeComment = Comment::where('commentable_type', (new Episode)->getMorphClass())->first();

    expect(Comment::count())->toBe(2)
        ->and($comments->first()->commentable_id)->toBe($article->id)
        ->and($comments->first()->legacy_nickname)->toBe('Gast')
        ->and($comments->first()->is_imported)->toBeTrue()
        ->and($episodeComment->commentable_id)->toBe(Episode::findByLegacy('stvcwebsite.episoden', 12)->id)
        ->and($episodeComment->body)->toBe('Promo');
});

it('is idempotent and keeps soft-deleted comments deleted', function () {
    commentNews();
    $keep = legacyComment(['kommentar' => 'A']);
    $gone = legacyComment(['kommentar' => 'B']);
    importComments();

    Comment::findByLegacy('stvcwebsite.artikelkommentare', $gone)->delete();
    importComments();

    expect(Comment::count())->toBe(1)
        ->and(Comment::withTrashed()->count())->toBe(2)
        ->and(Comment::findByLegacy('stvcwebsite.artikelkommentare', $gone)->trashed())->toBeTrue()
        ->and(Comment::findByLegacy('stvcwebsite.artikelkommentare', $keep)->trashed())->toBeFalse();
});

it('maps rubrics 23 and 31 to their series', function () {
    expect(config('stvc-import.rubric_series')[23])->toBe(1)
        ->and(config('stvc-import.rubric_series')[31])->toBe(5);
});

it('keeps the moderation of an existing comment and never selects e-mail or ip', function () {
    commentNews();
    $id = legacyComment(['email' => 'geheim@example.net', 'ip' => '10.1.2.3']);
    importComments();

    $comment = Comment::findByLegacy('stvcwebsite.artikelkommentare', $id);
    $comment->forceFill(['is_hidden' => true])->save();

    $queries = [];
    DB::connection('legacy')->listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });
    importComments();

    $selects = array_filter($queries, fn (string $sql) => str_contains($sql, 'artikelkommentare'));

    expect($comment->fresh()->is_hidden)->toBeTrue()
        ->and($selects)->not->toBeEmpty()
        ->and(implode("\n", $selects))->not->toContain('*')->not->toContain('email')->not->toContain('`ip`');
});
