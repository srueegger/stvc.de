<?php

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

it('is accessible', function (string $path) {
    assertAccessible($path);
})->with(['/anmelden', '/registrieren', '/email-bestaetigen', '/konto-zurueckholen']);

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
})->with(['/anmelden', '/registrieren', '/email-bestaetigen', '/konto-zurueckholen']);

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

it('keeps what is typed and ticked before Livewire has started', function () {
    User::factory()->create(['name' => 'Testmitglied']);
    $page = visit('/');
    delayLivewireScript();

    $page->click('Anmelden')
        ->assertPathIs('/anmelden')
        ->type('#login-identifier', 'Testmitglied')
        ->type('#login-password', 'password')
        ->click('input[type="checkbox"]')
        ->assertScript('window.Livewire === undefined')
        ->script("window.__started = false; document.addEventListener('livewire:initialized', () => { window.__started = true; })");

    $page->script('new Promise((resolve) => { const t = setInterval(() => { if (window.__started) { clearInterval(t); resolve(); } }, 20); })');

    $page->assertValue('#login-identifier', 'Testmitglied')
        ->assertValue('#login-password', 'password')
        ->assertChecked('input[type="checkbox"]')
        ->click('@login-submit')
        ->waitForText('Noch keine Artikel')
        ->assertPathIs('/')
        ->assertNoJavaScriptErrors();

    expect(User::where('name', 'Testmitglied')->first()->last_login_at)->not->toBeNull();
});

it('never restores the registration honeypot', function () {
    $page = visit('/');
    delayLivewireScript();

    $page->click('Registrieren')
        ->assertPathIs('/registrieren')
        ->assertScript('window.Livewire === undefined')
        ->script("const h = document.querySelector('#register-website'); h.value = 'spam'; h.dispatchEvent(new Event('input', { bubbles: true })); window.__started = false; document.addEventListener('livewire:initialized', () => { window.__started = true; })");

    $page->script('new Promise((resolve) => { const t = setInterval(() => { if (window.__started) { clearInterval(t); resolve(); } }, 20); })');

    $page->assertValue('#register-website', '')
        ->assertNoJavaScriptErrors();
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

it('requests a reclaim link and shows the answer accessibly', function (string $mode) {
    $page = visit('/konto-zurueckholen');
    $page = $mode === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->assertSee('Kontaktseite')
        ->type('#reset-identifier', 'Niemand')
        ->click('@reset-request-submit')
        ->waitForText('Wenn ein Konto dazu existiert')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);

it('shows the reset form accessibly', function () {
    $user = User::factory()->legacyUnclaimed()->create(['email' => 'alt@example.test']);
    $token = Password::broker('reclaim')->createToken($user);

    assertAccessible(route('password.reset', ['token' => $token, 'email' => 'alt@example.test'], absolute: false));
});

it('shows an invalid reset link accessibly with a link to request a new one', function () {
    assertAccessible('/passwort-zuruecksetzen/ungueltig?email=niemand%40example.test');

    visit('/passwort-zuruecksetzen/ungueltig')
        ->assertSee('ungültig oder abgelaufen')
        ->assertSee('Neuen Link anfordern');
});

it('does not scroll horizontally at 375 px on the reset form', function () {
    $user = User::factory()->legacyUnclaimed()->create(['email' => 'alt@example.test']);
    $token = Password::broker('reclaim')->createToken($user);

    visit(route('password.reset', ['token' => $token, 'email' => 'alt@example.test'], absolute: false))->on()->mobile()
        ->assertSee('Neues Passwort setzen')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});

it('reclaims a legacy account with the form and logs in', function () {
    $user = User::factory()->legacyUnclaimed()->create(['name' => 'Altmitglied', 'email' => 'alt@example.test']);
    $token = Password::broker('reclaim')->createToken($user);

    visit(route('password.reset', ['token' => $token, 'email' => 'alt@example.test'], absolute: false))
        ->inDarkMode()
        ->type('#reset-password', 'kurz')
        ->type('#reset-password-confirmation', 'kurz')
        ->click('@reset-submit')
        ->waitForText('mindestens 10 Zeichen')
        ->assertNoAccessibilityIssues()
        ->clear('#reset-password')
        ->clear('#reset-password-confirmation')
        ->type('#reset-password', 'neues-passwort-123')
        ->type('#reset-password-confirmation', 'neues-passwort-123')
        ->click('@reset-submit')
        ->waitForText('Willkommen zurück')
        ->assertPathIs('/konto')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->isClaimed())->toBeTrue();
});
