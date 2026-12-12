<?php

use App\Models\User;
use Illuminate\Support\Facades\URL;

it('is accessible', function (string $path) {
    assertAccessible($path);
})->with(['/anmelden', '/registrieren', '/email-bestaetigen']);

it('shows an invalid confirmation link accessibly with the resend form', function () {
    assertAccessible('/email-bestaetigen/1/'.sha1('x'));
});

it('shows the already-confirmed hint of a reused link accessibly', function () {
    $user = User::factory()->create();

    assertAccessible(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
});

it('shows the verification notice accessibly to an unverified member', function () {
    $this->actingAs(User::factory()->unverified()->create());

    assertAccessible('/email-bestaetigen');
});

it('does not scroll horizontally at 375 px', function (string $path) {
    visit($path)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
})->with(['/anmelden', '/registrieren', '/email-bestaetigen']);

it('shows login errors accessibly', function (string $mode) {
    $page = visit('/anmelden');
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->type('#login-identifier', 'Niemand')
        ->type('#login-password', 'falsches-passwort')
        ->click('@login-submit')
        ->waitForText('Nickname/E-Mail oder Passwort falsch')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('logs in with the form', function () {
    User::factory()->create(['name' => 'Testmitglied']);

    visit('/anmelden')
        ->type('#login-identifier', 'Testmitglied')
        ->type('#login-password', 'password')
        ->click('@login-submit')
        ->waitForText('Noch keine Artikel')
        ->assertPathIs('/')
        ->assertNoJavaScriptErrors();

    expect(User::where('name', 'Testmitglied')->first()->last_login_at)->not->toBeNull();
});

it('registers and shows the notice, and shows a taken nickname accessibly', function () {
    User::factory()->create(['name' => 'Vergeben']);

    $page = visit('/registrieren')->inDarkMode();
    $page->type('#register-name', 'vergeben')
        ->type('#register-email', 'neu@example.test')
        ->type('#register-password', 'geheim-genug-123')
        ->type('#register-password-confirmation', 'geheim-genug-123')
        ->wait(3)
        ->click('@register-submit')
        ->waitForText('Dieser Nickname ist vergeben')
        ->assertSee('Konto zurückholen')
        ->assertNoAccessibilityIssues();

    $page->clear('#register-name')
        ->type('#register-name', 'Neues Mitglied')
        ->click('@register-submit')
        ->waitForText('Wir haben dir eine E-Mail geschickt')
        ->assertPathIs('/email-bestaetigen')
        ->assertDontSee('Abmelden')
        ->assertSee('Bestätigungslink erneut senden')
        ->assertNoJavaScriptErrors();

    expect(User::where('name', 'Neues Mitglied')->first()?->hasRole('mitglied'))->toBeTrue();
});
