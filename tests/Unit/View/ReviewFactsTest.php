<?php

use App\Models\ReviewSubject;
use App\View\ReviewFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function factsSubject(string $state, array $attributes): ReviewSubject
{
    return ReviewSubject::factory()->{$state}()->make($attributes);
}

it('labels details by type', function () {
    $book = factsSubject('book', ['details' => ['isbn' => '123', 'publisher' => 'Heyne', 'pages' => 320, 'price' => 9.99, 'volume' => 2, 'year' => 2020]]);
    $labels = array_column(ReviewFacts::details($book), 'label');

    expect($labels)->toBe(['ISBN', 'Verlag', 'Seiten', 'Preis', 'Band', 'Jahr']);
    expect(ReviewFacts::details($book)[3]['value'])->toBe("9,99\u{a0}€");

    $game = factsSubject('game', ['details' => ['publisher' => 'Acme', 'developer' => 'Dev', 'genre' => 'Action', 'release' => '2021-03-04', 'min_hardware' => 'PC', 'recommended_hardware' => 'Besser PC']]);
    $details = ReviewFacts::details($game);

    expect(array_column($details, 'label'))->toBe(['Publisher', 'Entwickler', 'Genre', 'Erscheinungstermin', 'Mindestanforderungen', 'Empfohlene Hardware']);
    expect($details[3]['value'])->toBe('4. März 2021');

    $film = factsSubject('film', ['details' => ['country' => 'USA', 'runtime' => 120, 'director' => 'X', 'cast' => 'A, B', 'original_title' => 'Orig']]);

    expect(array_column(ReviewFacts::details($film), 'label'))->toBe(['Land', 'Laufzeit', 'Regie', 'Darsteller', 'Originaltitel']);
    expect(ReviewFacts::details($film)[1]['value'])->toBe('120 Min.');
});

it('capitalises unknown keys and skips empty values', function () {
    $facts = ReviewFacts::details(factsSubject('film', ['details' => ['soundtrack' => 'Gut', 'leer' => '', 'nichts' => null, 'liste' => ['a', 'b']]]));

    expect($facts)->toBe([
        ['label' => 'Soundtrack', 'value' => 'Gut', 'url' => null],
        ['label' => 'Liste', 'value' => 'a, b', 'url' => null],
    ]);
    expect(ReviewFacts::details(factsSubject('film', ['details' => null])))->toBe([]);
});

it('links websites only with http(s)', function () {
    $facts = ReviewFacts::details(factsSubject('game', ['details' => ['website' => 'https://example.org/x']]));
    expect($facts[0])->toBe(['label' => 'Website', 'value' => 'https://example.org/x', 'url' => 'https://example.org/x']);

    $facts = ReviewFacts::details(factsSubject('game', ['details' => ['website' => 'javascript:alert(1)']]));
    expect($facts[0]['url'])->toBeNull()->and($facts[0]['value'])->toBe('javascript:alert(1)');

    expect(ReviewFacts::details(factsSubject('game', ['details' => ['website' => 'www.example.org']]))[0]['url'])->toBeNull();
});

it('labels scores and applies the scale of the type', function () {
    $film = factsSubject('film', ['scores' => ['action' => 4, 'humor' => 'gut', 'spannung' => '3', 'erotik' => 6, 'anspruch' => 5, 'unbekannt' => 1]]);

    expect(ReviewFacts::scores($film))->toBe([
        ['label' => 'Action', 'value' => '4', 'max' => 5],
        ['label' => 'Humor', 'value' => 'gut', 'max' => null],
        ['label' => 'Spannung', 'value' => '3', 'max' => 5],
        ['label' => 'Erotik', 'value' => '6', 'max' => null],
        ['label' => 'Anspruch', 'value' => '5', 'max' => 5],
        ['label' => 'Unbekannt', 'value' => '1', 'max' => 5],
    ]);

    $game = factsSubject('game', ['scores' => ['grafik' => 4, 'sound' => 5, 'bedienung' => 0, 'spieltiefe' => 2, 'multiplayer' => 1]]);

    expect(array_column(ReviewFacts::scores($game), 'max'))->toBe([4, null, 4, 4, 4]);
    expect(array_column(ReviewFacts::scores($game), 'label'))->toBe(['Grafik', 'Sound', 'Bedienung', 'Spieltiefe', 'Mehrspieler']);
});

it('shows book scores as text without a scale', function () {
    $book = factsSubject('book', ['scores' => ['spannung' => 3]]);

    expect(ReviewFacts::scores($book))->toBe([['label' => 'Spannung', 'value' => '3', 'max' => null]]);
    expect(ReviewFacts::scores(factsSubject('book', ['scores' => null])))->toBe([]);
});

it('formats only a complete release date', function () {
    $value = fn (string $release) => ReviewFacts::details(factsSubject('game', ['details' => ['release' => $release]]))[0]['value'];

    expect($value('2021-03-04'))->toBe('4. März 2021')
        ->and($value('2021'))->toBe('2021')
        ->and($value('2021-03'))->toBe('2021-03')
        ->and($value('2021-02-31'))->toBe('2021-02-31')
        ->and($value('Frühjahr 2021'))->toBe('Frühjahr 2021');
});
