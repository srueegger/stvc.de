<?php

use App\Livewire\Auth\RequestReset;
use App\Livewire\Auth\ResetPassword;
use App\Members\ClaimAccount;
use App\Models\User;
use App\Notifications\ReclaimAccountNotification;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Notification::fake();
});

function reclaimTestRequest(string $identifier): Testable
{
    return livewire(RequestReset::class)
        ->set('identifier', $identifier)
        ->call('send');
}

function reclaimTestLegacyUser(array $attributes = []): User
{
    return User::factory()->legacyUnclaimed()->create(array_merge([
        'name' => 'Altmitglied',
        'email' => 'alt@example.test',
    ], $attributes));
}

function reclaimTestResetForm(string $token, string $email): Testable
{
    return Livewire::withQueryParams(['email' => $email])
        ->test(ResetPassword::class, ['token' => $token]);
}

// --- Anfordern -------------------------------------------------------------

it('sends the reclaim mail to an unreclaimed legacy account by nickname', function () {
    $user = reclaimTestLegacyUser();

    reclaimTestRequest('altmitglied')
        ->assertHasNoErrors()
        ->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertSentTo($user, ReclaimAccountNotification::class);
    Notification::assertNotSentTo($user, ResetPasswordNotification::class);
});

it('sends the same mail for the email address in another spelling', function () {
    $user = reclaimTestLegacyUser();

    reclaimTestRequest('  ALT@Example.TEST ')
        ->assertHasNoErrors()
        ->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertSentTo($user, ReclaimAccountNotification::class);
});

it('sends the normal reset mail to a regular account', function () {
    $user = User::factory()->create(['name' => 'Kirk', 'email' => 'kirk@example.test']);

    reclaimTestRequest('Kirk')->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
    Notification::assertNotSentTo($user, ReclaimAccountNotification::class);
});

it('answers identically for an unknown identifier and sends nothing', function () {
    reclaimTestRequest('Niemand')
        ->assertHasNoErrors()
        ->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertNothingSent();
});

it('answers identically for an account without email and sends nothing', function () {
    reclaimTestLegacyUser(['email' => null]);

    reclaimTestRequest('Altmitglied')
        ->assertHasNoErrors()
        ->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertNothingSent();
});

it('sends nothing for an anonymized account', function () {
    reclaimTestLegacyUser(['anonymized_at' => now()]);

    reclaimTestRequest('Altmitglied')->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertNothingSent();
});

it('treats identifiers with invisible characters as unknown', function () {
    reclaimTestLegacyUser();

    reclaimTestRequest("Altmitglied\u{200B}")->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertNothingSent();
});

it('hashes a dummy token when nothing is sent (equal timing)', function () {
    Hash::spy();

    reclaimTestRequest('Niemand');

    Hash::shouldHaveReceived('make')->once();
});

it('queues both mails', function () {
    expect(new ReclaimAccountNotification('t'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new ResetPasswordNotification('t'))->toBeInstanceOf(ShouldQueue::class);
});

it('throttles the fourth request per identifier and IP, also for spelling variants', function () {
    $user = reclaimTestLegacyUser();

    foreach (['Altmitglied', 'altmitglied', "ALTMITGLIED\u{200B}"] as $identifier) {
        reclaimTestRequest($identifier)->assertSee(RequestReset::SENT_MESSAGE);
    }

    reclaimTestRequest(' AltMitglied ')
        ->assertHasErrors(['identifier'])
        ->assertSee('Zu viele Anfragen')
        ->assertDontSee(RequestReset::SENT_MESSAGE);

    // Die zweite Schreibweise faellt unter das stille Limit pro Konto (ein Link alle 5 Minuten).
    Notification::assertSentToTimes($user, ReclaimAccountNotification::class, 1);
});

it('always shows the contact path and is noindex', function () {
    $this->get('/konto-zurueckholen')
        ->assertOk()
        ->assertSee('href="'.route('pages.show', 'kontakt').'"', false)
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('links login and registration to the reclaim page', function (string $path) {
    $this->get($path)->assertSee('href="'.route('password.request').'"', false);
})->with(['/anmelden', '/registrieren']);

it('writes a welcome back text into the reclaim mail with a 7-day link', function () {
    $user = reclaimTestLegacyUser();

    $mail = (new ReclaimAccountNotification('abc'))->toMail($user);

    expect(implode(' ', $mail->introLines))->toContain('Willkommen zurück auf stvc.de')
        ->and($mail->actionUrl)->toStartWith(route('password.reset', ['token' => 'abc']));
});

// --- Einloesen -------------------------------------------------------------

it('claims a legacy account with the token, logs in and keeps pending roles', function () {
    $user = reclaimTestLegacyUser(['pending_roles' => ['admin', 'moderator']]);
    $token = Password::broker('reclaim')->createToken($user);

    reclaimTestResetForm($token, 'alt@example.test')
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('resetPassword')
        ->assertHasNoErrors()
        ->assertRedirect('/konto');

    $user->refresh();

    expect($user->isClaimed())->toBeTrue()
        ->and(Hash::check('neues-passwort-123', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Auth::id())->toBe($user->id)
        ->and($user->pending_roles)->toBe(['admin', 'moderator'])
        ->and($user->hasRole('admin'))->toBeFalse()
        ->and($user->hasRole('mitglied'))->toBeTrue()
        ->and(session('status'))->toBe(ResetPassword::SUCCESS_MESSAGE);

    // Token ist verbraucht.
    expect(Password::broker('reclaim')->tokenExists($user, $token))->toBeFalse();
});

it('rejects a reclaim token after 7 days and 1 minute', function () {
    $user = reclaimTestLegacyUser();
    $token = Password::broker('reclaim')->createToken($user);

    $this->travel(7 * 24 * 60 + 1)->minutes();

    reclaimTestResetForm($token, 'alt@example.test')
        ->assertSee(ResetPassword::INVALID_MESSAGE)
        ->assertSee('href="'.route('password.request').'"', false)
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('resetPassword')
        ->assertNoRedirect();

    expect($user->fresh()->isClaimed())->toBeFalse()
        ->and(Auth::check())->toBeFalse();
});

it('accepts a reclaim token after 6 days', function () {
    $user = reclaimTestLegacyUser();
    $token = Password::broker('reclaim')->createToken($user);

    $this->travel(6)->days();

    reclaimTestResetForm($token, 'alt@example.test')
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('resetPassword')
        ->assertRedirect('/konto');

    expect($user->fresh()->isClaimed())->toBeTrue();
});

it('resets the password of a regular account within 60 minutes', function () {
    $user = User::factory()->create(['email' => 'kirk@example.test']);
    $token = Password::broker('users')->createToken($user);

    $this->travel(59)->minutes();

    reclaimTestResetForm($token, 'kirk@example.test')
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('resetPassword')
        ->assertRedirect('/konto');

    expect(Hash::check('neues-passwort-123', $user->fresh()->password))->toBeTrue()
        ->and(Auth::id())->toBe($user->id);
});

it('rejects a normal reset token after 61 minutes', function () {
    $user = User::factory()->create(['email' => 'kirk@example.test']);
    $token = Password::broker('users')->createToken($user);

    $this->travel(61)->minutes();

    reclaimTestResetForm($token, 'kirk@example.test')
        ->assertSee(ResetPassword::INVALID_MESSAGE)
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('resetPassword')
        ->assertNoRedirect();

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue()
        ->and(Auth::check())->toBeFalse();
});

it('rejects a wrong token or email', function (string $token, string $email) {
    $user = reclaimTestLegacyUser();
    Password::broker('reclaim')->createToken($user);

    reclaimTestResetForm($token, $email)->assertSee(ResetPassword::INVALID_MESSAGE);
})->with([
    'wrong token' => ['falsch', 'alt@example.test'],
    'unknown email' => ['falsch', 'niemand@example.test'],
]);

it('rejects the token of an anonymized account', function () {
    $user = reclaimTestLegacyUser();
    $token = Password::broker('reclaim')->createToken($user);
    $user->forceFill(['anonymized_at' => now()])->save();

    reclaimTestResetForm($token, 'alt@example.test')->assertSee(ResetPassword::INVALID_MESSAGE);
});

it('validates the new password', function () {
    $user = reclaimTestLegacyUser();
    $token = Password::broker('reclaim')->createToken($user);

    reclaimTestResetForm($token, 'alt@example.test')
        ->set('password', 'kurz')
        ->set('password_confirmation', 'anders')
        ->call('resetPassword')
        ->assertHasErrors(['password']);

    expect($user->fresh()->isClaimed())->toBeFalse();
});

it('claims without touching an existing verification and claim date', function () {
    $user = User::factory()->create(['claimed_at' => now()->subYear(), 'email_verified_at' => now()->subYear()]);
    $claimed = $user->claimed_at->toDateTimeString();

    app(ClaimAccount::class)->handle($user, 'neues-passwort-123');

    expect($user->fresh()->claimed_at->toDateTimeString())->toBe($claimed)
        ->and($user->fresh()->hasRole('mitglied'))->toBeTrue();
});

// --- Fix-Runde 1 -------------------------------------------------------------

it('computes exactly one hash comparison on the reset page in every failing case', function (string $case) {
    $user = User::factory()->create(['email' => 'kirk@example.test']);

    if ($case === 'expired token' || $case === 'wrong token') {
        Password::broker('users')->createToken($user);
    }
    if ($case === 'expired token') {
        $this->travel(61)->minutes();
    }

    Hash::spy();

    reclaimTestResetForm('falsch', $case === 'unknown address' ? 'niemand@example.test' : 'kirk@example.test')
        ->assertSee(ResetPassword::INVALID_MESSAGE);

    Hash::shouldHaveReceived('check')->once();
})->with(['unknown address', 'known address without token', 'expired token', 'wrong token']);

it('also compares once on submit with an unknown address', function () {
    $component = reclaimTestResetForm('falsch', 'niemand@example.test');

    Hash::spy();

    $component->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('resetPassword');

    Hash::shouldHaveReceived('check')->once();
});

it('throttles the reset page per IP', function () {
    foreach (range(1, 10) as $attempt) {
        $this->get('/passwort-zuruecksetzen/falsch?email=niemand%40example.test')->assertOk();
    }

    $this->get('/passwort-zuruecksetzen/falsch?email=niemand%40example.test')->assertStatus(429);
});

it('throttles submitting the reset form per IP', function () {
    $component = reclaimTestResetForm('falsch', 'niemand@example.test');

    foreach (range(1, ResetPassword::MAX_SUBMITS_PER_MINUTE) as $attempt) {
        $component->call('resetPassword')->assertHasNoErrors();
    }

    $component->call('resetPassword')
        ->assertHasErrors(['password'])
        ->assertSee('Zu viele Versuche');
});

it('logs out other sessions after a password change', function () {
    $user = User::factory()->create();

    $this->withSession([Auth::guard()->getName() => $user->id])->get('/')->assertOk();
    Auth::forgetGuards();
    $this->get('/')->assertOk();
    expect(Auth::id())->toBe($user->id);

    app(ClaimAccount::class)->handle($user->fresh(), 'neues-passwort-123');
    Auth::forgetGuards();

    $this->get('/')->assertRedirect('/anmelden');
    $this->assertGuest();
});

it('sends at most one link per account every 5 minutes, silently', function () {
    $user = reclaimTestLegacyUser();

    reclaimTestRequest('Altmitglied')->assertSee(RequestReset::SENT_MESSAGE);
    $first = DB::table('password_reset_tokens')->where('email', 'alt@example.test')->value('token');

    $this->travel(4)->minutes();
    reclaimTestRequest('alt@example.test')->assertHasNoErrors()->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertSentToTimes($user, ReclaimAccountNotification::class, 1);
    expect(DB::table('password_reset_tokens')->where('email', 'alt@example.test')->value('token'))->toBe($first);

    $this->travel(2)->minutes();
    reclaimTestRequest('alt@example.test')->assertSee(RequestReset::SENT_MESSAGE);

    Notification::assertSentToTimes($user, ReclaimAccountNotification::class, 2);
});

it('keeps a fresh invitation link valid against new requests', function () {
    $user = reclaimTestLegacyUser();
    $token = Password::broker('reclaim')->createToken($user);

    Hash::spy();
    reclaimTestRequest('Altmitglied')->assertSee(RequestReset::SENT_MESSAGE);
    // Gleiche Rechenzeit wie ein neuer Token.
    Hash::shouldHaveReceived('make')->once();

    Notification::assertNothingSent();
    expect(Password::broker('reclaim')->tokenExists($user, $token))->toBeTrue();
});
