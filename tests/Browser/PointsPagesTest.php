<?php

use App\Models\PointStatistic;
use App\Models\PointTransaction;
use App\Models\User;

beforeEach(function () {
    foreach (range(1, 5) as $i) {
        $user = User::factory()->create(['name' => "Pilot {$i}", 'character_points' => 3000 - $i * 100]);
        PointStatistic::factory()->for($user)->create(['week_points' => 100 * $i]);
    }
    User::factory()->legacyUnclaimed()->create(['name' => 'Altkadett', 'character_points' => 50]);
});

it('shows the leaderboard accessibly in both themes', function () {
    assertAccessible('/mitglieder/rangliste');
});

it('shows the weekly leaderboard accessibly in both themes', function () {
    assertAccessible('/mitglieder/rangliste?zeitraum=woche');
});

it('shows the own points page accessibly in both themes', function () {
    $me = User::factory()->create(['name' => 'Ich', 'points' => 500, 'character_points' => 1500]);
    PointTransaction::factory()->for($me)->count(3)->create();
    $this->actingAs($me);

    assertAccessible('/konto/punkte');
});

it('works on 375 px without horizontal overflow', function (string $path) {
    $this->actingAs(User::factory()->create(['points' => 500, 'character_points' => 1500]));

    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['/mitglieder/rangliste', '/mitglieder/rangliste?zeitraum=woche', '/konto/punkte']);
