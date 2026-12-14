<?php

use App\Members\BirthdayDisplay;
use App\Members\ProfilePresenter;
use App\Members\Visibility;
use App\Models\Award;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Mitglied mit ausgefuelltem Profil (erfundene Werte).
 *
 * @param  array<string, mixed>  $user
 * @param  array<string, mixed>  $profile
 */
function memberProfileUser(array $user = [], array $profile = []): User
{
    $member = User::factory()->create(['name' => 'Kirk', ...$user]);
    $member->profile()->create([
        'hobbies' => 'Holodeck-Romane',
        'favorite_series' => 'Raumschiff Testprise',
        'favorite_film' => 'Der Testfilm',
        'favorite_character' => 'Captain Beispiel',
        'favorite_music' => 'Weltraumklänge',
        'homepage_url' => 'https://example.org/logbuch',
        'homepage_name' => 'Mein Logbuch',
        'motto' => 'Mutig voran.',
        ...$profile,
    ]);

    return $member;
}

it('shows the released fields of a public profile', function () {
    $this->travelTo(Carbon::parse('2026-12-12 12:00'));
    memberProfileUser([
        'rank' => 'Commander',
        'legacy_registered_at' => Carbon::parse('2004-03-07'),
        'last_seen_at' => Carbon::parse('2026-11-20 08:00'),
    ]);

    $this->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertSee('<h1', false)
        ->assertSeeText('Kirk')
        ->assertSeeText('Commander')
        ->assertSeeText('7. März 2004')
        ->assertSeeText('November 2026')
        ->assertDontSeeText('20. November 2026')
        ->assertSeeText('Holodeck-Romane')
        ->assertSeeText('Raumschiff Testprise')
        ->assertSeeText('Der Testfilm')
        ->assertSeeText('Captain Beispiel')
        ->assertSeeText('Weltraumklänge')
        ->assertSeeText('Mutig voran.')
        ->assertSee('href="https://example.org/logbuch" rel="nofollow ugc noopener"', false)
        ->assertSeeText('Mein Logbuch')
        ->assertSee('data-test="avatar-placeholder"', false)
        ->assertDontSee('name="robots"', false)
        ->assertSee('aria-label="Community"', false);
});

it('falls back to the registration date and the rank Kadett', function () {
    $this->travelTo(Carbon::parse('2026-12-12 12:00'));
    User::factory()->create(['name' => 'Neuling', 'created_at' => Carbon::parse('2026-05-02')]);

    $this->get('/mitglieder/Neuling')
        ->assertOk()
        ->assertSeeText('Kadett')
        ->assertSeeText('2. Mai 2026');
});

it('shows the avatar of a member', function () {
    $member = memberProfileUser();
    $member->addMedia(UploadedFile::fake()->image('avatar.jpg', 300, 300))->toMediaCollection('avatar');

    $this->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertSee($member->fresh()->getFirstMedia('avatar')->getUrl('profile'), false)
        ->assertDontSee('data-test="avatar-placeholder"', false);
});

it('links the homepage only for http and https addresses', function () {
    memberProfileUser(profile: ['homepage_url' => 'javascript:alert(1)', 'homepage_name' => 'Falle']);

    $this->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertDontSee('javascript:alert', false)
        ->assertDontSeeText('Falle');
});

it('escapes profile texts', function () {
    memberProfileUser(profile: ['motto' => xss(), 'hobbies' => xss()]);

    assertEscaped($this->get('/mitglieder/Kirk')->assertOk());
});

it('hides birthday and location with visibility members from guests, also in meta and JSON-LD', function () {
    $this->travelTo(Carbon::parse('2026-12-12 12:00'));
    memberProfileUser(profile: [
        'birthday' => '1980-03-12',
        'birthday_visibility' => Visibility::Members,
        'birthday_display' => BirthdayDisplay::Full,
        'location' => 'Testhausen',
        'location_visibility' => Visibility::Members,
    ]);

    $guest = $this->get('/mitglieder/Kirk')->assertOk();
    foreach (['Testhausen', '12.03.1980', '1980-03-12', 'März 1980', '12.03.', '12. März', '46 Jahre', 'Geburtstag', 'Wohnort'] as $secret) {
        expect($guest->getContent())->not->toContain($secret);
    }

    $this->actingAs(User::factory()->create(['name' => 'Spock']))
        ->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertSeeText('Testhausen')
        ->assertSeeText('12. März 1980');
});

it('hides members-only fields from a signed-in but unverified account (I1)', function () {
    $this->travelTo(Carbon::parse('2026-12-12 12:00'));
    memberProfileUser(profile: [
        'birthday' => '1980-03-12',
        'birthday_visibility' => Visibility::Members,
        'birthday_display' => BirthdayDisplay::Full,
        'location' => 'Testhausen',
        'location_visibility' => Visibility::Members,
    ]);

    $response = $this->actingAs(User::factory()->unverified()->create(['name' => 'Unbestaetigt']))
        ->get('/mitglieder/Kirk')
        ->assertOk();

    foreach (['Testhausen', '1980', '12. März'] as $secret) {
        expect($response->getContent())->not->toContain($secret);
    }
});

it('shows the age instead of the date with birthday display age', function () {
    $this->travelTo(Carbon::parse('2026-12-12 12:00'));
    memberProfileUser(profile: [
        'birthday' => '1980-03-12',
        'birthday_visibility' => Visibility::Public,
        'birthday_display' => BirthdayDisplay::Age,
    ]);

    $response = $this->get('/mitglieder/Kirk')->assertOk()->assertSeeText('46 Jahre');

    expect($response->getContent())->not->toContain('1980')->not->toContain('12. März');
});

it('keeps private birthday and location for the owner only', function () {
    $owner = memberProfileUser(profile: [
        'birthday' => '1980-03-12',
        'birthday_display' => BirthdayDisplay::Full,
        'location' => 'Testhausen',
    ]);

    $this->actingAs(User::factory()->create(['name' => 'Spock']))
        ->get('/mitglieder/Kirk')->assertOk()->assertDontSeeText('Testhausen');

    $this->actingAs($owner)->get('/mitglieder/Kirk')->assertOk()->assertSeeText('Testhausen');
});

it('passes only the released fields to the view', function () {
    $owner = memberProfileUser(profile: ['location' => 'Testhausen', 'location_visibility' => Visibility::Members]);

    $guestView = ProfilePresenter::for($owner, null);
    $memberView = ProfilePresenter::for($owner, User::factory()->create());

    expect($guestView['location'])->toBeNull()
        ->and($memberView['location'])->toBe('Testhausen')
        ->and(collect($guestView)->flatten()->contains(fn ($v) => $v instanceof User))->toBeFalse();
});

it('shows only nickname, rank and member since for an unclaimed legacy account', function () {
    $legacy = User::factory()->legacyUnclaimed()->create(['name' => 'Altkadett', 'legacy_rank' => 'Fähnrich', 'last_seen_at' => now()]);
    $legacy->profile()->create([
        'motto' => 'Altes Motto',
        'hobbies' => 'Alte Hobbies',
        'location' => 'Altstadt',
        'location_visibility' => Visibility::Public,
    ]);

    $this->get('/mitglieder/Altkadett')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('rel="canonical"', false)
        ->assertSeeText('Altkadett')
        ->assertSeeText('Fähnrich')
        ->assertSeeText('Mitglied seit')
        ->assertDontSeeText('Altes Motto')
        ->assertDontSeeText('Alte Hobbies')
        ->assertDontSeeText('Altstadt')
        ->assertDontSeeText('Zuletzt aktiv');
});

it('redirects a different spelling to the stored nickname', function () {
    User::factory()->create(['name' => 'kirk']);

    $this->get('/mitglieder/KIRK')->assertStatus(301)->assertRedirect('/mitglieder/kirk');
});

it('reaches nicknames with umlauts and spaces', function () {
    User::factory()->create(['name' => 'Späher Sieben']);

    $this->get('/mitglieder/'.rawurlencode('Späher Sieben'))->assertOk()->assertSeeText('Späher Sieben');
    $this->get('/mitglieder/'.rawurlencode('späher sieben'))->assertStatus(301)
        ->assertRedirect('/mitglieder/Sp%C3%A4her%20Sieben');
    // Akzente zaehlen (P4).
    $this->get('/mitglieder/'.rawurlencode('Spaher Sieben'))->assertNotFound();
});

it('reaches nicknames with slash, plus and percent from the legacy data', function (string $name) {
    $member = User::factory()->legacyUnclaimed()->create(['name' => $name]);

    expect($member->profileUrl())->toBe('/mitglieder/'.rawurlencode($name));
    $this->get($member->profileUrl())->assertOk()->assertSeeText($name);
})->with(['Data/Lore', 'Q+Q', '100% Vulkan', 'Wer?']);

it('answers 404 for anonymized, unknown and unverified new members', function () {
    User::factory()->anonymized()->create(['name' => 'Verschwunden']);
    User::factory()->unverified()->create(['name' => 'Unbestaetigt']);

    $this->get('/mitglieder/Verschwunden')->assertNotFound();
    $this->get('/mitglieder/Unbekannt')->assertNotFound();
    $this->get('/mitglieder/Unbestaetigt')->assertNotFound();
});

it('builds the profile url from the route', function () {
    expect(User::factory()->make(['name' => 'Späher Sieben'])->profileUrl())
        ->toBe('/mitglieder/Sp%C3%A4her%20Sieben');
});

it('never shows the email address', function () {
    memberProfileUser(['email' => 'kirk-geheim@example.org']);

    expect($this->get('/mitglieder/Kirk')->assertOk()->getContent())->not->toContain('kirk-geheim@example.org');
    expect($this->get('/mitglieder')->assertOk()->getContent())->not->toContain('kirk-geheim@example.org');
    expect($this->actingAs(User::factory()->create())->get('/mitglieder/Kirk')->getContent())
        ->not->toContain('kirk-geheim@example.org');
});

it('keeps profiles out of the sitemap', function () {
    memberProfileUser();

    expect($this->get('/sitemap.xml')->assertOk()->getContent())->not->toContain('/mitglieder');
});

it('lists members by nickname by default and links their profiles', function () {
    User::factory()->create(['name' => 'Zora']);
    User::factory()->create(['name' => 'anton']);
    User::factory()->create(['name' => 'Berta']);

    $this->get('/mitglieder')
        ->assertOk()
        ->assertSee('<h1', false)
        ->assertSeeInOrder(['anton', 'Berta', 'Zora'])
        ->assertSee('href="/mitglieder/Berta"', false)
        ->assertSee('aria-current="page"', false);
});

it('sorts the member list by rank points and by newest', function () {
    User::factory()->create(['name' => 'Wenig', 'character_points' => 10, 'created_at' => now()->subDays(3)]);
    User::factory()->create(['name' => 'Viel', 'character_points' => 5000, 'created_at' => now()->subDays(1)]);
    User::factory()->create(['name' => 'Mittel', 'character_points' => 300, 'created_at' => now()->subDays(2)]);

    $this->get('/mitglieder?sortierung=rang')->assertOk()->assertSeeInOrder(['Viel', 'Mittel', 'Wenig']);
    $this->get('/mitglieder?sortierung=neueste')->assertOk()->assertSeeInOrder(['Viel', 'Mittel', 'Wenig']);
});

it('searches by nickname prefix and filters active accounts', function () {
    User::factory()->create(['name' => 'Kirk']);
    User::factory()->create(['name' => 'Kira']);
    User::factory()->create(['name' => 'Sokir']);
    User::factory()->legacyUnclaimed()->create(['name' => 'Kiruna']);
    User::factory()->claimed()->create(['name' => 'Kiro']);

    $this->get('/mitglieder?suche=kir')
        ->assertOk()
        ->assertSeeText('Kirk')->assertSeeText('Kira')->assertSeeText('Kiruna')->assertSeeText('Kiro')
        ->assertDontSeeText('Sokir');

    $this->get('/mitglieder?suche=kir&aktiv=1')
        ->assertOk()
        ->assertSeeText('Kirk')->assertSeeText('Kiro')
        ->assertDontSeeText('Kiruna');
});

it('treats wildcards in the search literally', function () {
    User::factory()->create(['name' => 'Kirk']);

    $this->get('/mitglieder?suche=%25')->assertOk()->assertDontSeeText('Kirk');
    $this->get('/mitglieder?suche=_irk')->assertOk()->assertDontSeeText('Kirk');
});

it('leaves anonymized and unverified new accounts out of the list', function () {
    User::factory()->create(['name' => 'Sichtbar']);
    User::factory()->anonymized()->create(['name' => 'Verschwunden']);
    User::factory()->unverified()->create(['name' => 'Unbestaetigt']);

    $this->get('/mitglieder')
        ->assertOk()
        ->assertSeeText('Sichtbar')
        ->assertDontSeeText('Verschwunden')
        ->assertDontSeeText('Unbestaetigt');
});

it('paginates 30 members per page and sets noindex from page 2', function () {
    foreach (range(1, 31) as $i) {
        User::factory()->create(['name' => sprintf('Crew %02d', $i)]);
    }

    $this->get('/mitglieder')
        ->assertOk()
        ->assertSeeText('Crew 30')
        ->assertDontSeeText('Crew 31')
        ->assertSee('rel="canonical"', false)
        ->assertDontSee('name="robots"', false);

    $this->get('/mitglieder?page=2')
        ->assertOk()
        ->assertSeeText('Crew 31')
        ->assertSee('<meta name="robots" content="noindex">', false);

    $this->get('/mitglieder?page=9')->assertNotFound();
});

it('lists members without N+1 queries', function () {
    $addMember = function (string $name): void {
        $user = User::factory()->create(['name' => $name, 'legacy_rank' => 'Leutnant']);
        $user->addMedia(UploadedFile::fake()->image('avatar.jpg', 120, 120))->toMediaCollection('avatar');
    };

    $addMember('Erster');
    $addMember('Zweiter');

    assertQueryCountStable('/mitglieder', function () use ($addMember) {
        $addMember('Dritter');
        $addMember('Vierter');
        $addMember('Fünfter');
    });
});

it('redirects old profile addresses to the profile', function (string $old) {
    User::factory()->legacyUnclaimed()->create(['name' => 'Späher Sieben']);

    $this->get($old)->assertStatus(301)->assertRedirect('/mitglieder/Sp%C3%A4her%20Sieben');
})->with([
    'Frameset' => '/community/frameset.stvc?feature=benutzerprofil&usernickname=Sp%E4her%20Sieben',
    'Frameset UTF-8' => '/community/frameset.php?feature=benutzerprofil&usernickname=Sp%C3%A4her+Sieben',
    'Frameset &amp;' => '/community/frameset.stvc?feature=benutzerprofil&amp;usernickname=sp%E4her%20sieben',
    'Innerer Rahmen' => '/community/frameset_innen.stvc?feature=benutzerprofil&usernickname=Sp%E4her%20Sieben&schnellmodus=2',
    'Profilseite' => '/community/profil.stvc?usernickname=Sp%E4her%20Sieben&seite=2',
]);

it('redirects old profile addresses of unknown members to the member list', function (string $old) {
    User::factory()->anonymized()->create(['name' => 'Verschwunden']);

    $this->get($old)->assertRedirect('/mitglieder');
})->with([
    '/community/frameset.stvc?feature=benutzerprofil&usernickname=Niemand',
    '/community/frameset.stvc?feature=benutzerprofil&usernickname=Verschwunden',
    '/community/profil.php',
]);

it('leaves other old community addresses to the folder fallback', function () {
    $this->get('/community/frameset.stvc?feature=forum')->assertStatus(302)->assertRedirect('/');
});

/**
 * Award mit winziger Grafik (erfunden).
 */
function memberProfileAward(string $key, string $name): Award
{
    $award = Award::query()->create(['key' => $key, 'name' => $name]);
    $award->addMedia(UploadedFile::fake()->image("{$key}.jpg", 40, 40))->toMediaCollection('image');

    return $award;
}

it('shows the awards of a member as images with the name as alt text', function () {
    $member = memberProfileUser();
    $member->awards()->attach([
        memberProfileAward('mitglied_test', 'Mitglied des Monats')->getKey() => ['position' => 0],
        memberProfileAward('sponsor_test', 'Sponsor')->getKey() => ['position' => 1],
    ]);

    $this->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertSee('data-test="member-awards"', false)
        ->assertSee('alt="Mitglied des Monats"', false)
        ->assertSee('alt="Sponsor"', false)
        ->assertSeeInOrder(['alt="Mitglied des Monats"', 'alt="Sponsor"'], false);
});

it('shows no awards section for a member without awards', function () {
    memberProfileUser();

    $this->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertDontSee('data-test="member-awards"', false)
        ->assertDontSeeText('Awards');
});

it('shows no awards of an unreclaimed legacy account', function () {
    $member = User::factory()->legacyUnclaimed()->create(['name' => 'Altkonto']);
    $member->awards()->attach(memberProfileAward('alt_test', 'Alt-Award')->getKey(), ['position' => 0]);

    $this->get('/mitglieder/Altkonto')
        ->assertOk()
        ->assertDontSee('data-test="member-awards"', false)
        ->assertDontSee('alt="Alt-Award"', false);
});
