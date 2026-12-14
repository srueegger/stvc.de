<?php

use App\Http\Controllers\Auth\VerifyEmailController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Members\LoginThrottleKey;
use App\Models\Page;
use App\Models\User;
use App\Notifications\RegistrationAttemptForExistingEmail;
use App\Notifications\VerifyMemberEmail;
use App\Routing\RedirectResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;

use function Pest\Livewire\livewire;

/**
 * Fills the registration form; waits past the minimum fill-in time unless $wait is 0.
 *
 * @param  array<string, string>  $overrides
 */
function memberAuthRegister(array $overrides = [], int $wait = 4): Testable
{
    $component = livewire(Register::class);
    test()->travel($wait)->seconds();

    $data = array_merge([
        'name' => 'Neues Mitglied',
        'email' => 'neu@example.test',
        'password' => 'geheim-genug-123',
        'password_confirmation' => 'geheim-genug-123',
    ], $overrides);

    foreach ($data as $field => $value) {
        $component->set($field, $value);
    }

    return $component->call('register');
}

// --- Anmelden --------------------------------------------------------------

it('logs in with nickname or email and sets last_login_at', function (string $identifier) {
    $user = User::factory()->create(['name' => 'Kirk', 'email' => 'kirk@example.test']);

    livewire(Login::class)
        ->set('identifier', $identifier)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect(Auth::id())->toBe($user->id)
        ->and($user->fresh()->last_login_at)->not->toBeNull();
})->with(['nickname' => 'Kirk', 'nickname other case' => 'kIRK', 'email' => 'kirk@example.test', 'email other case' => 'KIRK@example.test']);

it('remembers the login when asked', function () {
    $user = User::factory()->create(['name' => 'Kirk', 'remember_token' => null]);

    livewire(Login::class)
        ->set('identifier', 'Kirk')
        ->set('password', 'password')
        ->set('remember', true)
        ->call('login')
        ->assertRedirect('/');

    expect($user->fresh()->remember_token)->not->toBeNull()
        ->and(Auth::check())->toBeTrue();
});

it('rejects a wrong password with the generic message', function () {
    User::factory()->create(['name' => 'Kirk']);

    livewire(Login::class)
        ->set('identifier', 'Kirk')
        ->set('password', 'falsch')
        ->call('login')
        ->assertHasErrors(['identifier'])
        ->assertSee('Nickname/E-Mail oder Passwort falsch');

    expect(Auth::check())->toBeFalse();
});

it('rejects an unreclaimed legacy account without password with the same message', function () {
    User::factory()->legacyUnclaimed()->create(['name' => 'Altmitglied']);

    livewire(Login::class)
        ->set('identifier', 'Altmitglied')
        ->set('password', 'irgendwas')
        ->call('login')
        ->assertHasErrors(['identifier'])
        ->assertSee('Nickname/E-Mail oder Passwort falsch');

    expect(Auth::check())->toBeFalse();
});

it('rejects an unknown identifier with the same message', function () {
    livewire(Login::class)
        ->set('identifier', 'niemand@example.test')
        ->set('password', 'irgendwas')
        ->call('login')
        ->assertHasErrors(['identifier'])
        ->assertSee('Nickname/E-Mail oder Passwort falsch');
});

it('checks a dummy hash when there is no password to compare (equal timing)', function (string $identifier) {
    User::factory()->legacyUnclaimed()->create(['name' => 'Altmitglied']);
    Hash::spy();

    livewire(Login::class)
        ->set('identifier', $identifier)
        ->set('password', 'irgendwas')
        ->call('login')
        ->assertSee('Nickname/E-Mail oder Passwort falsch');

    Hash::shouldHaveReceived('check')->once()->with('irgendwas', Login::DUMMY_HASH);
})->with(['unknown identifier' => 'niemand@example.test', 'legacy account without password' => 'Altmitglied']);

it('rejects identifiers with invisible characters with the generic message', function () {
    User::factory()->create(['name' => 'Kirk']);

    livewire(Login::class)
        ->set('identifier', "Kirk\u{200B}")
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors(['identifier'])
        ->assertSee('Nickname/E-Mail oder Passwort falsch');

    $this->assertGuest();
});

it('counts zero-width variants on the same login limit', function (string $variant) {
    User::factory()->create(['name' => 'Kirk']);

    foreach (range(1, 5) as $attempt) {
        livewire(Login::class)->set('identifier', $attempt % 2 ? 'Kirk' : $variant)->set('password', 'falsch')->call('login')
            ->assertSee('Nickname/E-Mail oder Passwort falsch');
    }

    foreach ([$variant, 'kirk'] as $identifier) {
        livewire(Login::class)
            ->set('identifier', $identifier)
            ->set('password', 'password')
            ->call('login')
            ->assertSee('Zu viele Anmeldeversuche');
    }

    $this->assertGuest();
})->with(['trailing' => "Kirk\u{200B}", 'inside' => "Ki\u{200B}rk", 'bom' => "\u{FEFF}Kirk"]);

/**
 * Error messages of five failed logins with $variants, then one with $final and the
 * right password of an existing account; numbers (seconds) neutralized.
 *
 * @param  list<string>  $variants
 * @return list<string>
 */
function memberAuthLoginAnswers(array $variants, string $final): array
{
    $answers = [];

    foreach ([...$variants, $final] as $identifier) {
        $errors = livewire(Login::class)->set('identifier', $identifier)->set('password', $identifier === $final ? 'password' : 'falsch')
            ->call('login')->errors();
        $answers[] = (string) preg_replace('/\d+/', '#', (string) $errors->first('identifier'));
    }

    return $answers;
}

it('answers accent variants of an existing and an unknown email identically (I3)', function () {
    User::factory()->create(['name' => 'Kirk', 'email' => 'kirk@example.test', 'password' => Hash::make('password')]);

    // Accents as combining marks: the rate limiter's own HTML-entity folding only covers
    // precomposed Latin letters, the collation of users.email ignores both.
    $marks = ["\u{0301}", "\u{0300}", "\u{0302}", "\u{0308}", "\u{0303}"];

    $existing = memberAuthLoginAnswers(array_map(fn ($m) => "ki{$m}rk@example.test", $marks), 'kirk@example.test');
    $unknown = memberAuthLoginAnswers(array_map(fn ($m) => "spo{$m}ck@example.test", $marks), 'spock@example.test');

    expect($existing)->toBe($unknown)
        ->and($existing[4])->toBe(Login::FAILED_MESSAGE)
        ->and($existing[5])->toContain('Zu viele Anmeldeversuche');
    $this->assertGuest();
});

it('keeps the nickname and the email of one account on separate limits (I3)', function () {
    User::factory()->create(['name' => 'Kirk', 'email' => 'kirk@example.test']);

    foreach (['Kirk', 'KIRK', 'kirk', 'kIrK', 'Kirk'] as $identifier) {
        livewire(Login::class)->set('identifier', $identifier)->set('password', 'falsch')->call('login')
            ->assertSee(Login::FAILED_MESSAGE);
    }

    // Case variants of the nickname share one key; the email and an accented nickname do not.
    livewire(Login::class)->set('identifier', 'KIRK')->set('password', 'password')->call('login')
        ->assertSee('Zu viele Anmeldeversuche');
    livewire(Login::class)->set('identifier', 'Kírk')->set('password', 'falsch')->call('login')
        ->assertSee(Login::FAILED_MESSAGE);
    livewire(Login::class)->set('identifier', 'kirk@example.test')->set('password', 'password')->call('login')
        ->assertHasNoErrors();
    $this->assertAuthenticated();
});

it('folds identifiers like the columns compare them (I3)', function () {
    $collations = collect(DB::select(
        'select column_name as c, collation_name as k from information_schema.columns where table_schema = database() and table_name = ? and column_name in (?, ?)',
        ['users', 'name', 'email'],
    ))->pluck('k', 'c');

    expect($collations['email'])->toBe(LoginThrottleKey::EMAIL_COLLATION)
        ->and($collations['name'])->toBe(LoginThrottleKey::NAME_COLLATION)
        ->and(LoginThrottleKey::for('Kírk@Example.test'))->toBe(LoginThrottleKey::for('kirk@example.test'))
        ->and(LoginThrottleKey::for("ki\u{0301}rk@example.test"))->toBe(LoginThrottleKey::for('kirk@example.test'))
        ->and(LoginThrottleKey::for('ｋｉｒｋ@example.test'))->toBe(LoginThrottleKey::for('kirk@example.test'))
        ->and(LoginThrottleKey::for("ki\u{200B}rk@example.test"))->toBe(LoginThrottleKey::for('kirk@example.test'))
        ->and(LoginThrottleKey::for('KIRK'))->toBe(LoginThrottleKey::for('kirk'))
        ->and(LoginThrottleKey::for('Kírk'))->not->toBe(LoginThrottleKey::for('Kirk'))
        ->and(LoginThrottleKey::for('kirk@example.test'))->not->toContain('kirk');
});

it('limits failed logins per IP across identifiers (I3)', function () {
    foreach (range(1, Login::MAX_IP_ATTEMPTS) as $attempt) {
        livewire(Login::class)->set('identifier', "probe{$attempt}@example.test")->set('password', 'falsch')->call('login')
            ->assertSee(Login::FAILED_MESSAGE);
    }

    livewire(Login::class)->set('identifier', 'noch-eine@example.test')->set('password', 'falsch')->call('login')
        ->assertSee('Zu viele Anmeldeversuche');
});

it('always shows the reclaim hint on the login page', function () {
    $this->get('/anmelden')
        ->assertOk()
        ->assertSee('Altes STVC-Konto?')
        ->assertSee('href="'.route('password.request').'"', false)
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('throttles the sixth login attempt per identifier and IP', function () {
    User::factory()->create(['name' => 'Kirk']);

    foreach (range(1, 5) as $attempt) {
        livewire(Login::class)->set('identifier', 'Kirk')->set('password', 'falsch')->call('login')
            ->assertSee('Nickname/E-Mail oder Passwort falsch');
    }

    livewire(Login::class)
        ->set('identifier', 'Kirk')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors(['identifier'])
        ->assertSee('Zu viele Anmeldeversuche');

    expect(Auth::check())->toBeFalse();
});

it('logs out per POST', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/abmelden')->assertRedirect('/');

    $this->assertGuest();
    $this->get('/abmelden')->assertStatus(405);
});

it('keeps the Filament login for the panel', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk();
});

it('sends logged-in users away from the guest pages', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/anmelden')->assertRedirect('/');
    $this->get('/registrieren')->assertRedirect('/');
});

// --- Registrieren ----------------------------------------------------------

it('registers a member, sends the verification mail and redirects to the notice', function () {
    Notification::fake();

    memberAuthRegister()
        ->assertHasNoErrors()
        ->assertRedirect('/email-bestaetigen');

    $user = User::where('email', 'neu@example.test')->firstOrFail();

    expect($user->name)->toBe('Neues Mitglied')
        ->and($user->hasRole('mitglied'))->toBeTrue()
        ->and($user->isClaimed())->toBeTrue()
        ->and($user->is_legacy)->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->profile)->not->toBeNull()
        ->and(session('status'))->toBe(Register::SUCCESS_MESSAGE);

    Notification::assertSentTo($user, VerifyMemberEmail::class);
    $this->assertGuest();
});

it('rejects a nickname that exists in another case with a reclaim link', function () {
    Notification::fake();
    User::factory()->legacyUnclaimed()->create(['name' => 'kirk']);

    memberAuthRegister(['name' => 'Kirk'])
        ->assertHasErrors(['name'])
        ->assertSee('Dieser Nickname ist vergeben. Ist es dein altes Konto?')
        ->assertSee('href="'.route('password.request').'"', false);

    expect(User::count())->toBe(1);
});

it('validates the nickname format', function (string $name) {
    Notification::fake();

    memberAuthRegister(['name' => $name])->assertHasErrors(['name']);

    expect(User::count())->toBe(0);
})->with(['too short' => 'ab', 'too long' => str_repeat('a', 31), 'digits only' => '12345', 'forbidden char' => 'Kirk<3', 'at sign' => 'kirk@home', 'zero width space' => "Kirk\u{200B}x", 'hangul filler' => "Kirk\u{3164}x", 'soft hyphen' => "Ki\u{00AD}rk"]);

it('accepts umlauts, digits, spaces and . - _ in nicknames', function () {
    Notification::fake();

    memberAuthRegister(['name' => 'Jörg_von-der.Föderation 2'])->assertHasNoErrors();

    expect(User::where('name', 'Jörg_von-der.Föderation 2')->exists())->toBeTrue();
});

it('validates email and password', function (array $overrides, string $field) {
    Notification::fake();

    memberAuthRegister($overrides)->assertHasErrors([$field]);

    expect(User::count())->toBe(0);
})->with([
    'invalid email' => [['email' => 'keine-adresse'], 'email'],
    'short password' => [['password' => 'kurz12345', 'password_confirmation' => 'kurz12345'], 'password'],
    'unconfirmed password' => [['password_confirmation' => 'etwas-anderes-1'], 'password'],
]);

it('answers a known email exactly like a new one and notifies the owner', function () {
    Notification::fake();
    $owner = User::factory()->create(['name' => 'Inhaber', 'email' => 'bekannt@example.test']);

    $known = memberAuthRegister(['name' => 'Anderer Name', 'email' => 'BEKANNT@example.test'])
        ->assertHasNoErrors()
        ->assertRedirect('/email-bestaetigen');
    $knownStatus = session('status');

    expect(User::count())->toBe(1)
        ->and($knownStatus)->toBe(Register::SUCCESS_MESSAGE);
    $this->assertGuest();

    Notification::assertSentTo($owner, RegistrationAttemptForExistingEmail::class);
    Notification::assertNotSentTo($owner, VerifyMemberEmail::class);

    session()->flush();
    memberAuthRegister(['name' => 'Ganz Neu', 'email' => 'unbekannt@example.test'])
        ->assertHasNoErrors()
        ->assertRedirect('/email-bestaetigen');

    // Ruling P7: same text, same target and the same auth state (not logged in) for both.
    expect(session('status'))->toBe($knownStatus)
        ->and(User::where('email', 'unbekannt@example.test')->exists())->toBeTrue();
    $this->assertGuest();
});

it('links the existing-email mail to reclaiming the account', function () {
    $owner = User::factory()->create(['name' => 'Inhaber']);

    $mail = (new RegistrationAttemptForExistingEmail)->toMail($owner);

    expect($mail->actionUrl)->toBe(url('/konto-zurueckholen'))
        ->and($mail->subject)->not->toBeEmpty()
        ->and(implode(' ', $mail->introLines))->toContain('Inhaber');
});

it('silently drops a filled honeypot with the same answer', function () {
    Notification::fake();

    memberAuthRegister(['website' => 'https://spam.example'])
        ->assertHasNoErrors()
        ->assertRedirect('/email-bestaetigen');

    expect(User::count())->toBe(0)
        ->and(Auth::check())->toBeFalse()
        ->and(session('status'))->toBe(Register::SUCCESS_MESSAGE);
    Notification::assertNothingSent();
});

it('creates no account when the form is submitted too fast', function () {
    Notification::fake();

    memberAuthRegister(wait: 1)->assertHasErrors(['form'])->assertNoRedirect();

    expect(User::count())->toBe(0);
});

it('rejects a tampered form timestamp', function () {
    Notification::fake();

    // #[Locked]: the client cannot replace the token (e.g. with another encrypted value of the app).
    expect(fn () => livewire(Register::class)->set('startedAt', 'x'))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect(User::count())->toBe(0);
});

it('rejects a form token older than two hours and accepts the renewed one', function () {
    Notification::fake();

    $component = memberAuthRegister(wait: Register::MAX_FORM_AGE_SECONDS + 1)->assertHasErrors(['form']);
    expect(User::count())->toBe(0);

    $this->travel(4)->seconds();
    $component->call('register')->assertHasNoErrors()->assertRedirect('/email-bestaetigen');

    expect(User::count())->toBe(1);
});

it('throttles the fourth registration per hour and IP', function () {
    Notification::fake();

    foreach (range(1, 3) as $i) {
        memberAuthRegister(['name' => "Mitglied {$i}x", 'email' => "m{$i}@example.test"])->assertHasNoErrors();
    }

    memberAuthRegister(['name' => 'Mitglied 4x', 'email' => 'm4@example.test'])
        ->assertHasErrors(['form'])
        ->assertSee('Zu viele Registrierungen');

    expect(User::count())->toBe(3);
});

it('serves the registration page with noindex', function () {
    $this->get('/registrieren')
        ->assertOk()
        ->assertSee('name="website"', false)
        ->assertSee('<meta name="robots" content="noindex">', false);
});

// --- E-Mail bestaetigen ------------------------------------------------------

/**
 * Signed verification link as the VerifyMemberEmail notification builds it.
 */
function memberAuthVerifyUrl(User $user, ?string $hash = null, int $minutes = 60): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
        'id' => $user->id,
        'hash' => $hash ?? sha1($user->email),
    ]);
}

it('verifies the email with the signed link and logs in without a session', function () {
    $user = User::factory()->unverified()->create();

    $this->get(memberAuthVerifyUrl($user))->assertRedirect('/konto');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

it('rejects a tampered hash, an unsigned and an expired link with a clear message', function (string $case) {
    $user = User::factory()->unverified()->create();

    $url = match ($case) {
        'tampered hash' => memberAuthVerifyUrl($user, sha1('andere@example.test')),
        'unsigned' => "/email-bestaetigen/{$user->id}/".sha1($user->email),
        'expired' => memberAuthVerifyUrl($user, minutes: 60),
    };

    if ($case === 'expired') {
        $this->travel(61)->minutes();
    }

    $this->get($url)->assertForbidden()->assertSee(VerifyEmailController::INVALID_LINK_MESSAGE)->assertSee('name="email"', false);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->assertGuest();
})->with(['tampered hash', 'unsigned', 'expired']);

it('rejects a signed link of a manipulated id', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();

    $this->get(memberAuthVerifyUrl($other, sha1($user->email)))->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('does not log in or verify an unreclaimed legacy account with a valid link', function () {
    $legacy = User::factory()->legacyUnclaimed()->create(['email' => 'alt@example.test']);

    $this->get(memberAuthVerifyUrl($legacy))->assertForbidden()->assertSee(VerifyEmailController::INVALID_LINK_MESSAGE);

    expect($legacy->fresh()->email_verified_at)->toBeNull();
    $this->assertGuest();
});

it('logs in only on the first confirmation (P9)', function () {
    $user = User::factory()->unverified()->create();
    $url = memberAuthVerifyUrl($user);

    $this->get($url)->assertRedirect('/konto');
    $this->assertAuthenticatedAs($user);

    Auth::logout();
    $this->get($url)->assertOk()
        ->assertSee(VerifyEmailController::ALREADY_VERIFIED_MESSAGE)
        ->assertSee('href="'.route('login').'"', false);
    $this->assertGuest();
});

it('sends no verification mail to legacy, passwordless or anonymized accounts', function () {
    Notification::fake();
    $legacy = User::factory()->legacyUnclaimed()->create(['email' => 'alt@example.test']);
    $passwordless = User::factory()->unverified()->create(['email' => 'ohne@example.test', 'password' => null]);
    $anonymized = User::factory()->unverified()->anonymized()->create(['email' => 'weg@example.test']);

    foreach (['alt@example.test', 'ohne@example.test', 'weg@example.test'] as $email) {
        $this->from('/email-bestaetigen')->post('/email-bestaetigen/senden', ['email' => $email])
            ->assertRedirect('/email-bestaetigen')
            ->assertSessionHas('status', VerifyEmailController::RESEND_MESSAGE);
    }

    $this->actingAs($passwordless)->post('/email-bestaetigen/senden')->assertRedirect();

    Notification::assertNothingSent();
    expect([$legacy, $passwordless, $anonymized])->each->not->toBeNull();
});

it('resends the verification mail to a signed-in unverified account with the button', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/email-bestaetigen')->assertOk()
        ->assertSee('Bestätigungslink erneut senden')
        ->assertDontSee('name="email"', false);
    $this->actingAs($user)->post('/email-bestaetigen/senden')->assertRedirect();

    Notification::assertSentTo($user, VerifyMemberEmail::class);
});

it('resends for guests with a generic answer, only to existing unverified accounts', function () {
    Notification::fake();
    $unverified = User::factory()->unverified()->create(['email' => 'offen@example.test']);
    $verified = User::factory()->create(['email' => 'fertig@example.test']);

    $answers = [];
    foreach (['OFFEN@example.test', 'fertig@example.test', 'niemand@example.test'] as $email) {
        $response = $this->from('/email-bestaetigen')->post('/email-bestaetigen/senden', ['email' => $email]);
        $response->assertRedirect('/email-bestaetigen')->assertSessionHasNoErrors();
        $answers[] = session('status');
    }

    expect(array_unique($answers))->toBe([VerifyEmailController::RESEND_MESSAGE]);
    Notification::assertSentTo($unverified, VerifyMemberEmail::class);
    Notification::assertSentToTimes($unverified, VerifyMemberEmail::class, 1);
    Notification::assertNotSentTo($verified, VerifyMemberEmail::class);
    $this->assertGuest();
});

it('throttles guest resends to three per hour per email and IP', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create(['email' => 'offen@example.test']);

    foreach (range(1, 3) as $i) {
        $this->from('/email-bestaetigen')->post('/email-bestaetigen/senden', ['email' => 'offen@example.test'])->assertSessionHasNoErrors();
        $this->travel(61)->seconds();
    }

    $this->from('/email-bestaetigen')->post('/email-bestaetigen/senden', ['email' => 'offen@example.test'])
        ->assertSessionHasErrors('email');

    Notification::assertSentToTimes($user, VerifyMemberEmail::class, 3);
});

it('shows the verification notice with the resend form to guests', function () {
    $this->get('/email-bestaetigen')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertSee('name="email"', false);
});

it('sends unverified members from member routes to the notice', function () {
    Route::middleware(['web', 'member'])->get('/_test/mitgliederbereich', fn () => 'drin');

    $this->actingAs(User::factory()->unverified()->create())
        ->get('/_test/mitgliederbereich')
        ->assertRedirect('/email-bestaetigen');

    $this->actingAs(User::factory()->create())
        ->get('/_test/mitgliederbereich')
        ->assertOk();

    Auth::logout();
    $this->get('/_test/mitgliederbereich')->assertRedirect('/anmelden');
});

it('writes the verification mail in German', function () {
    $user = User::factory()->unverified()->create();

    $mail = (new VerifyMemberEmail)->toMail($user);

    expect($mail->subject)->toBe('Bitte bestätige deine E-Mail-Adresse')
        ->and($mail->actionText)->toBe('E-Mail-Adresse bestätigen');
});

it('queues both registration mails, so both branches answer equally fast', function () {
    expect(new VerifyMemberEmail)->toBeInstanceOf(ShouldQueue::class)
        ->and(new RegistrationAttemptForExistingEmail)->toBeInstanceOf(ShouldQueue::class);
});

// --- Reservierte Pfade -------------------------------------------------------

it('reserves the member slugs', function (string $slug) {
    expect(Page::RESERVED_SLUGS)->toContain($slug)
        ->and(RedirectResolver::SITE_PREFIXES)->toContain($slug);
})->with(['mitglieder', 'konto', 'anmelden', 'abmelden', 'registrieren', 'konto-zurueckholen', 'passwort-zuruecksetzen', 'email-bestaetigen']);

it('reserves the nickname rangliste in any spelling', function (string $name) {
    memberAuthRegister(['name' => $name])
        ->assertHasErrors(['name'])
        ->assertSee(Register::NAME_RESERVED);

    expect(User::query()->where('email', 'neu@example.test')->exists())->toBeFalse();
})->with(['rangliste', 'Rangliste', 'RANGLISTE', ' rangliste ']);
