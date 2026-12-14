<?php

use App\Community\Ratings\RatingScale;
use App\Livewire\Community\RateMember;
use App\Models\MemberRating;
use App\Models\User;
use App\Points\MemberStanding;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/** @return array{anna: User, ben: User} two verified members */
function ratingsTestPair(): array
{
    return ['anna' => User::factory()->create(['name' => 'Anna Bewertet']), 'ben' => User::factory()->create(['name' => 'Ben Bewerter'])];
}

function ratingsTestRate(User $rater, User $rated, mixed $score, string $opinion)
{
    return Livewire::actingAs($rater)->test(RateMember::class, ['member' => $rated])
        ->set('score', $score)
        ->set('opinion', $opinion)
        ->call('save');
}

it('a member rates another with score and opinion', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();

    ratingsTestRate($ben, $anna, '8', '  Hilfsbereit im Forum.  ')->assertHasNoErrors();

    $rating = MemberRating::query()->sole();
    expect($rating->rated_id)->toBe($anna->id)
        ->and($rating->rater_id)->toBe($ben->id)
        ->and($rating->score)->toBe(8)
        ->and($rating->opinion)->toBe('Hilfsbereit im Forum.')
        ->and($rating->is_legacy)->toBeFalse()
        ->and($anna->fresh()->ratingsCount())->toBe(1)
        ->and($anna->fresh()->ratingAverage())->toBe(8.0)
        ->and(RatingScale::label(8))->toBe('Liebenswert');
});

it('rating again changes the existing rating', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    MemberRating::factory()->create(['rated_id' => $anna->id, 'rater_id' => $ben->id, 'score' => 4, 'opinion' => 'Launisch.']);

    Livewire::actingAs($ben)->test(RateMember::class, ['member' => $anna])
        ->assertSet('score', '4')
        ->assertSet('opinion', 'Launisch.')
        ->set('score', '9')
        ->set('opinion', 'Hat sich gebessert.')
        ->call('save')
        ->assertHasNoErrors();

    $rating = MemberRating::query()->sole();
    expect($rating->score)->toBe(9)->and($rating->opinion)->toBe('Hat sich gebessert.');
});

it('rejects self, admin, unclaimed targets, scores outside 1-10 and empty or overlong opinions', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    $admin = User::factory()->withRole('admin')->create();
    $unclaimed = User::factory()->legacyUnclaimed()->create();

    ratingsTestRate($ben, $ben, '5', 'Ich bin toll.')->assertHasErrors(['rating']);
    ratingsTestRate($ben, $admin, '5', 'Admin.')->assertHasErrors(['rating']);
    ratingsTestRate($ben, $unclaimed, '5', 'Altkonto.')->assertHasErrors(['rating']);
    ratingsTestRate($admin, $anna, '5', 'Admin bewertet.')->assertHasNoErrors();
    ratingsTestRate($ben, $anna, '0', 'Zu tief.')->assertHasErrors(['score']);
    ratingsTestRate($ben, $anna, '11', 'Zu hoch.')->assertHasErrors(['score']);
    ratingsTestRate($ben, $anna, '', 'Ohne Wert.')->assertHasErrors(['score']);
    ratingsTestRate($ben, $anna, '5', "  \n ")->assertHasErrors(['opinion']);
    ratingsTestRate($ben, $anna, '5', str_repeat('a', 1001))->assertHasErrors(['opinion']);
    ratingsTestRate(User::factory()->unverified()->create(), $anna, '5', 'Unbestätigt.')->assertHasErrors(['rating']);

    expect(MemberRating::query()->where('rater_id', '!=', $admin->id)->count())->toBe(0);

    ratingsTestRate($ben, $anna, '5', str_repeat('ä', 1000))->assertHasNoErrors();
    expect(MemberRating::query()->where('rater_id', $ben->id)->count())->toBe(1);
});

it('does not let a guest rate', function () {
    ['anna' => $anna] = ratingsTestPair();

    Livewire::test(RateMember::class, ['member' => $anna])->set('score', '5')->set('opinion', 'Gast.')->call('save')->assertForbidden();
    expect(MemberRating::count())->toBe(0);
});

it('allows 10 changes per hour and then asks to wait', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    RateLimiter::clear('member-rating:'.$ben->id);

    foreach (range(1, 10) as $i) {
        ratingsTestRate($ben, $anna, (string) (($i % 10) + 1), "Meinung {$i}")->assertHasNoErrors();
    }

    ratingsTestRate($ben, $anna, '3', 'Elfte Änderung.')->assertHasErrors(['rating']);
    expect(MemberRating::query()->sole()->opinion)->toBe('Meinung 10');
});

it('the profile shows the rounded average with its label and paginated opinions', function () {
    ['anna' => $anna] = ratingsTestPair();

    $this->get($anna->profileUrl())->assertOk()->assertSee('Noch keine Meinungen');

    foreach (range(1, 11) as $i) {
        MemberRating::factory()->create([
            'rated_id' => $anna->id,
            'score' => $i === 1 ? 7 : 8,
            'opinion' => "Meinung Nummer {$i}",
            'created_at' => now()->subDays(20 - $i),
            'updated_at' => now()->subDays(20 - $i),
        ]);
    }

    // (7 + 10 * 8) / 11 = 7.91 -> 8 "Liebenswert"
    $first = $this->get($anna->profileUrl())->assertOk()
        ->assertSee('Liebenswert')
        ->assertSee('11 Meinungen')
        ->assertSee('Meinung Nummer 11')
        ->assertSee('Meinung Nummer 2')
        ->assertDontSee('Meinung Nummer 1<', false);
    expect(substr_count($first->getContent(), 'data-test="rating-item"'))->toBe(10);

    $this->get($anna->profileUrl().'?meinungen=2')->assertOk()
        ->assertSee('Meinung Nummer 1<', false)
        ->assertDontSee('Meinung Nummer 11');
});

it('shows no rating section on unclaimed legacy and admin profiles', function () {
    $unclaimed = User::factory()->legacyUnclaimed()->create(['name' => 'Altkonto Alt']);
    $admin = User::factory()->withRole('admin')->create(['name' => 'Admin Chef']);

    $this->get($unclaimed->profileUrl())->assertOk()->assertDontSee('data-test="member-ratings"', false);
    $this->get($admin->profileUrl())->assertOk()->assertDontSee('data-test="member-ratings"', false);
});

it('the rating changes the character points of the rated member', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    $before = $anna->fresh()->character_points;

    ratingsTestRate($ben, $anna, '8', 'Gut.');
    $after = $anna->fresh()->character_points;

    // 8 * 1000 / 5.7238 = 1397.7
    expect($after - $before)->toBeBetween(1397, 1398);

    ratingsTestRate($ben, $anna, '2', 'Doch nicht.');
    expect($anna->fresh()->character_points - $before)->toBeBetween(349, 350);
});

it('an admin deletes an opinion with a log entry', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    $admin = User::factory()->withRole('admin')->create();
    $rating = MemberRating::factory()->create(['rated_id' => $anna->id, 'rater_id' => $ben->id, 'score' => 9, 'opinion' => 'Streng geheim.']);
    MemberStanding::refresh($anna);
    expect($anna->fresh()->character_points)->toBeGreaterThan(1000);

    // Neither members nor the rated member delete opinions.
    Livewire::actingAs($ben)->test(RateMember::class, ['member' => $anna])->call('confirmDelete', $rating->id)->assertForbidden();
    Livewire::actingAs($anna)->test(RateMember::class, ['member' => $anna])->call('confirmDelete', $rating->id)->assertForbidden();

    Livewire::actingAs($admin)->test(RateMember::class, ['member' => $anna])
        ->call('confirmDelete', $rating->id)
        ->assertSee('wirklich löschen')
        ->call('abortDelete')
        ->assertDontSee('wirklich löschen');
    expect(MemberRating::count())->toBe(1);

    Livewire::actingAs($admin)->test(RateMember::class, ['member' => $anna])
        ->call('confirmDelete', $rating->id)
        ->call('delete')
        ->assertDontSee('Streng geheim.');

    expect(MemberRating::count())->toBe(0)
        ->and($anna->fresh()->character_points)->toBeLessThan(10);

    $activity = Activity::query()->where('log_name', 'ratings')->where('description', 'rating-deleted')->sole();
    expect($activity->causer_id)->toBe($admin->id)
        ->and($activity->properties->all())->toBe(['rated_id' => $anna->id, 'rater_id' => $ben->id, 'score' => 9]);
});

it('opinions are escaped', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    MemberRating::factory()->create(['rated_id' => $anna->id, 'rater_id' => $ben->id, 'opinion' => '<script>alert(1)</script> <b>fett</b>']);

    $this->get($anna->profileUrl())->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<b>fett</b>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('names the ten levels of the scale', function () {
    expect(collect(range(1, 10))->map(fn ($s) => RatingScale::label($s))->all())->toBe([
        'Grauenhaft', 'Zwielichtig', 'Egoistisch', 'Launisch', 'Ganz OK', 'Nett', 'Freundlich', 'Liebenswert', 'Vorbildlich', 'Perfekt',
    ]);
});

it('does not add queries per opinion on the profile', function () {
    ['anna' => $anna] = ratingsTestPair();
    MemberRating::factory()->count(2)->create(['rated_id' => $anna->id]);
    $this->actingAs(User::factory()->create());

    $this->get($anna->profileUrl())->assertOk(); // warms up per-process caches (permissions, schema)

    assertQueryCountStable($anna->profileUrl(), fn () => MemberRating::factory()->count(5)->create(['rated_id' => $anna->id]));
});

it('renders no rating section or form on a closed profile', function () {
    $unclaimed = User::factory()->legacyUnclaimed()->create(['name' => 'Altkonto Zu']);
    $this->actingAs(User::factory()->create());

    $this->get($unclaimed->profileUrl())->assertOk()
        ->assertDontSee('member-ratings', false)
        ->assertDontSee('rating-form', false);
});

it('rejects tampering and deletes nothing', function () {
    ['anna' => $anna, 'ben' => $ben] = ratingsTestPair();
    $admin = User::factory()->withRole('admin')->create();
    $other = User::factory()->create();
    MemberRating::factory()->create(['rated_id' => $anna->id, 'rater_id' => $ben->id]);
    $foreign = MemberRating::factory()->create(['rated_id' => $other->id]);

    $component = Livewire::actingAs($admin)->test(RateMember::class, ['member' => $anna]);

    // Locked properties cannot be set from the client.
    expect(fn () => $component->set('deleting', $foreign->id))->toThrow(Exception::class, 'Cannot update locked property');
    expect(fn () => $component->set('member', $other->id))->toThrow(Exception::class, 'Cannot update locked property');

    // A rating of another profile is not selected for deletion, so delete does nothing.
    Livewire::actingAs($admin)->test(RateMember::class, ['member' => $anna])
        ->call('confirmDelete', $foreign->id)
        ->assertSet('deleting', null)
        ->call('delete');

    expect(MemberRating::count())->toBe(2)
        ->and(Activity::query()->where('log_name', 'ratings')->count())->toBe(0);
});

it('shows the name of a legacy rater or Unbekannt without a profile link', function () {
    ['anna' => $anna] = ratingsTestPair();
    MemberRating::factory()->create(['rated_id' => $anna->id, 'rater_id' => null, 'rater_name' => 'Altautor Ohne Konto', 'opinion' => 'Aus alter Zeit.']);
    MemberRating::factory()->create(['rated_id' => $anna->id, 'rater_id' => null, 'rater_name' => null, 'opinion' => 'Ohne Namen.', 'updated_at' => now()->subDay()]);

    $html = $this->get($anna->profileUrl())->assertOk()
        ->assertSee('Altautor Ohne Konto')
        ->assertSee('Unbekannt')
        ->getContent();

    expect($html)->not->toContain('href="/mitglieder/Altautor');
});

it('falls back to the previous page after deleting the last opinion of the last page', function () {
    ['anna' => $anna] = ratingsTestPair();
    $admin = User::factory()->withRole('admin')->create();
    foreach (range(1, 11) as $i) {
        MemberRating::factory()->create(['rated_id' => $anna->id, 'opinion' => "Meinung {$i}", 'updated_at' => now()->subDays(20 - $i)]);
    }
    $last = MemberRating::query()->where('opinion', 'Meinung 1')->sole();

    Livewire::actingAs($admin)->test(RateMember::class, ['member' => $anna])
        ->call('gotoPage', 2, 'meinungen')
        ->assertSee('Meinung 1')
        ->call('confirmDelete', $last->id)
        ->call('delete')
        ->assertSet('paginators.meinungen', 1)
        ->assertSee('Meinung 11')
        ->assertSee('10 Meinungen');
});
