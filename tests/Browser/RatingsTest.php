<?php

use App\Models\MemberRating;
use App\Models\User;

/** @return array{anna: User, ben: User} a rated member with 12 opinions and a member who may rate her */
function ratingsBrowserTestFixture(): array
{
    $anna = User::factory()->create(['name' => 'Anna Bewertet']);
    $ben = User::factory()->create(['name' => 'Ben Bewerter']);

    foreach (range(1, 12) as $i) {
        MemberRating::factory()->create([
            'rated_id' => $anna->id,
            'score' => ($i % 10) + 1,
            'opinion' => "Meinung Nummer {$i}\nin zwei Zeilen.",
            'updated_at' => now()->subDays(30 - $i),
        ]);
    }

    return compact('anna', 'ben');
}

it('shows a profile with ratings and the form accessibly in both themes', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsBrowserTestFixture();
    $this->actingAs($ben);

    assertAccessible($anna->profileUrl());
});

it('shows the ratings of a profile accessibly for guests and the second page', function () {
    ['anna' => $anna] = ratingsBrowserTestFixture();

    assertAccessible($anna->profileUrl());
    assertAccessible($anna->profileUrl().'?meinungen=2');
});

it('works on 375 px without horizontal overflow', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsBrowserTestFixture();
    $this->actingAs($ben);

    visit($anna->profileUrl())->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($anna->profileUrl())->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
});

it('rates a member and changes the rating in the browser', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsBrowserTestFixture();
    $this->actingAs($ben);

    visit($anna->profileUrl())
        ->select('[data-test="rating-score"]', '9')
        ->fill('[data-test="rating-opinion"]', 'Immer freundlich im Forum.')
        ->click('[data-test="rating-submit"]')
        ->assertSee('Deine Bewertung ist gespeichert.')
        ->assertSee('Immer freundlich im Forum.')
        ->assertSee('13 Meinungen')
        ->assertNoJavaScriptErrors();

    expect(MemberRating::query()->where('rater_id', $ben->id)->sole()->score)->toBe(9);

    visit($anna->profileUrl())
        ->assertSee('Deine Bewertung ändern')
        ->select('[data-test="rating-score"]', '3')
        ->click('[data-test="rating-submit"]')
        ->assertSee('Deine Bewertung ist gespeichert.');

    expect(MemberRating::query()->where('rater_id', $ben->id)->sole()->score)->toBe(3)
        ->and(MemberRating::query()->where('rated_id', $anna->id)->count())->toBe(13);
});

it('shows the delete button and its confirmation accessibly for admins', function () {
    $anna = User::factory()->create(['name' => 'Anna Bewertet']);
    MemberRating::factory()->create(['rated_id' => $anna->id, 'opinion' => 'Eine einzige Meinung.']);
    $this->actingAs(User::factory()->withRole('admin')->create());

    assertAccessible($anna->profileUrl());

    visit($anna->profileUrl())
        ->click('[data-test="rating-delete"]')
        ->assertSee('wirklich löschen')
        ->assertNoAccessibilityIssues();
});
