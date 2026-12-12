<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Models\Page;
use App\Models\User;
use App\Notifications\RegistrationAttemptForExistingEmail;
use App\Routing\RedirectResolver;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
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

it('always shows the reclaim hint on the login page', function () {
    $this->get('/anmelden')
        ->assertOk()
        ->assertSee('Altes STVC-Konto?')
        ->assertSee('href="'.url('/konto-zurueckholen').'"', false)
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
        ->and(Auth::id())->toBe($user->id)
        ->and(session('status'))->toBe(Register::SUCCESS_MESSAGE);

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects a nickname that exists in another case with a reclaim link', function () {
    Notification::fake();
    User::factory()->legacyUnclaimed()->create(['name' => 'kirk']);

    memberAuthRegister(['name' => 'Kirk'])
        ->assertHasErrors(['name'])
        ->assertSee('Dieser Nickname ist vergeben. Ist es dein altes Konto?')
        ->assertSee('href="'.url('/konto-zurueckholen').'"', false);

    expect(User::count())->toBe(1);
});

it('validates the nickname format', function (string $name) {
    Notification::fake();

    memberAuthRegister(['name' => $name])->assertHasErrors(['name']);

    expect(User::count())->toBe(0);
})->with(['too short' => 'ab', 'too long' => str_repeat('a', 31), 'digits only' => '12345', 'forbidden char' => 'Kirk<3', 'at sign' => 'kirk@home']);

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
        ->and(Auth::check())->toBeFalse()
        ->and($knownStatus)->toBe(Register::SUCCESS_MESSAGE);

    Notification::assertSentTo($owner, RegistrationAttemptForExistingEmail::class);
    Notification::assertNotSentTo($owner, VerifyEmail::class);

    session()->flush();
    memberAuthRegister(['name' => 'Ganz Neu', 'email' => 'unbekannt@example.test'])
        ->assertHasNoErrors()
        ->assertRedirect('/email-bestaetigen');

    expect(session('status'))->toBe($knownStatus);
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

    $component = livewire(Register::class);
    $this->travel(5)->seconds();

    // Livewire's snapshot checksum already blocks changes from the browser; the token itself must still be signed.
    $component->set('startedAt', (string) now()->subMinute()->getTimestamp())
        ->set('name', 'Neues Mitglied')
        ->set('email', 'neu@example.test')
        ->set('password', 'geheim-genug-123')
        ->set('password_confirmation', 'geheim-genug-123')
        ->call('register')
        ->assertHasErrors(['form']);

    expect(User::count())->toBe(0);
});

it('throttles the fourth registration per hour and IP', function () {
    Notification::fake();

    foreach (range(1, 3) as $i) {
        session()->flush();
        Auth::logout();
        memberAuthRegister(['name' => "Mitglied {$i}x", 'email' => "m{$i}@example.test"])->assertHasNoErrors();
    }

    Auth::logout();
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

it('verifies the email with the signed link', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($url)->assertRedirect('/email-bestaetigen');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects an unsigned verification link', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get("/email-bestaetigen/{$user->id}/".sha1($user->email))->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('resends the verification mail', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post('/email-bestaetigen/senden')->assertRedirect();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('shows the verification notice to guests and members', function () {
    $this->get('/email-bestaetigen')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    $this->actingAs(User::factory()->unverified()->create())->get('/email-bestaetigen')->assertOk()->assertSee('erneut senden');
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

    $mail = (new VerifyEmail)->toMail($user);

    expect($mail->subject)->toBe('Bitte bestätige deine E-Mail-Adresse')
        ->and($mail->actionText)->toBe('E-Mail-Adresse bestätigen');
});

// --- Reservierte Pfade -------------------------------------------------------

it('reserves the member slugs', function (string $slug) {
    expect(Page::RESERVED_SLUGS)->toContain($slug)
        ->and(RedirectResolver::SITE_PREFIXES)->toContain($slug);
})->with(['mitglieder', 'konto', 'anmelden', 'abmelden', 'registrieren', 'konto-zurueckholen', 'passwort-zuruecksetzen', 'email-bestaetigen']);
