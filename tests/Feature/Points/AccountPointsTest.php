<?php

use App\Models\ForumPost;
use App\Models\PointStatistic;
use App\Models\PointTransaction;
use App\Models\User;
use App\Points\PointReason;

/** Der tägliche Besuchsbonus ist schon vergeben: Stand und Buchungen bleiben, wie der Test sie anlegt. */
function pointsMember(array $attributes = []): User
{
    return User::factory()->create(['last_visit_bonus_on' => now()->setTimezone(config('app.timezone'))->toDateString(), ...$attributes]);
}

it('shows the member\'s own bookings only', function () {
    $me = pointsMember(['points' => 120, 'character_points' => 800]);
    $other = User::factory()->create();
    $post = ForumPost::factory()->create();

    PointTransaction::factory()->for($me)->create(['reason' => PointReason::DailyVisit, 'amount' => 5, 'base_amount' => 5, 'counts_toward_limit' => false]);
    PointTransaction::factory()->for($me)->create([
        'reason' => PointReason::ForumPost, 'amount' => 100, 'base_amount' => 50, 'happy_hour' => true,
        'subject_type' => $post->getMorphClass(), 'subject_id' => $post->id,
    ]);
    PointTransaction::factory()->for($other)->create(['reason' => PointReason::Bonus, 'amount' => 777, 'base_amount' => 777, 'counts_toward_limit' => false]);

    $response = $this->actingAs($me)->get(route('account.points'))->assertOk();

    $response->assertSee('Täglicher Besuch')
        ->assertSee('Forenbeitrag')
        ->assertSee('Happy Hour')
        ->assertSee('+100')
        ->assertDontSee('Bonus')
        ->assertDontSee('777')
        ->assertSee('href="'.$post->url().'"', false);
});

it('shows the points still missing to the next rank', function () {
    $me = pointsMember(['points' => 1, 'character_points' => 1500, 'rank' => 'Kadett']);

    $this->actingAs($me)->get(route('account.points'))
        ->assertOk()
        ->assertSee('Kadett')
        ->assertSee('500')
        ->assertSee('Fähnrich');
});

it('shows the activity rate parts and today\'s points against the limit', function () {
    $me = pointsMember(['activity_rate' => 42.5]);
    PointStatistic::factory()->for($me)->create(['week_points' => 100]);
    PointTransaction::factory()->for($me)->create(['amount' => 50]);

    $this->actingAs($me)->get(route('account.points'))
        ->assertOk()
        ->assertSee('Aktivitätsquote')
        ->assertSee('Woche')
        ->assertSee('Monat')
        ->assertSee('Jahr')
        ->assertSee('Gesamt')
        ->assertSee("50 von 3'000")
        ->assertSee('12:00');
});

it('has no next rank for the highest rank', function () {
    $me = pointsMember(['character_points' => 12000, 'rank' => 'Captain']);

    $this->actingAs($me)->get(route('account.points'))->assertOk()->assertSee('Captain')->assertSee('höchsten Rang');
});

it('paginates the bookings by 30', function () {
    $me = pointsMember();
    PointTransaction::factory()->for($me)->count(35)->create();

    $this->actingAs($me)->get(route('account.points'))->assertOk();
    expect(substr_count($this->actingAs($me)->get(route('account.points'))->getContent(), 'data-test="booking-row"'))->toBe(30);
});

it('redirects guests to the login', function () {
    $this->get(route('account.points'))->assertRedirect(route('login'));
});

it('answers 404 for a page beyond the last one', function () {
    $me = pointsMember();

    $this->actingAs($me)->get(route('account.points', ['page' => 4]))->assertNotFound();
});

it('offers Meine Punkte in the user menu', function () {
    $this->actingAs(pointsMember())->get(route('home'))
        ->assertOk()
        ->assertSee('data-test="user-menu-points"', false)
        ->assertSee('Meine Punkte');
});
