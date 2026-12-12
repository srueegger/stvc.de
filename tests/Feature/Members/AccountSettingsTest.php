<?php

use App\Livewire\Account\AccountSettings;
use App\Livewire\Account\ProfileSettings;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Members\AnonymizeMember;
use App\Members\AvatarFiles;
use App\Members\Events\MemberAnonymized;
use App\Members\ProfilePresenter;
use App\Members\Visibility;
use App\Models\Award;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChangeAttemptForExistingEmail;
use App\Notifications\EmailChangedNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Spatie\Permission\Models\Role;

use function Pest\Livewire\livewire;

/** Bestaetigtes Mitglied mit Passwort "password" (Factory) und leerem Profil. */
function accountTestMember(array $attributes = []): User
{
    $user = User::factory()->claimed()->create(['name' => 'Kirk', 'email' => 'kirk@example.test', ...$attributes]);
    $user->assignRole(Role::findOrCreate('mitglied', 'web'));
    $user->profile()->create();

    return $user;
}

function accountTestSettings(User $user): Testable
{
    test()->actingAs($user);

    return livewire(AccountSettings::class);
}

/** Session-Wert, den AuthenticateSession fuer einen Passwort-Hash speichert. */
function accountTestPasswordHash(?string $hash): string
{
    return Auth::guard('web')->hashPasswordForCookie($hash);
}

/**
 * JPEG with an EXIF block: camera make "STVC-EXIF-MARKER" and GPS latitude (invented).
 */
function accountTestJpegWithGps(): string
{
    $image = imagecreatetruecolor(300, 300);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();

    $make = "STVC-EXIF-MARKER\0";
    $ifd0 = pack('v', 2)
        .pack('vvVV', 0x010F, 2, strlen($make), 38)
        .pack('vvVV', 0x8825, 4, 1, 56)
        .pack('V', 0);
    $gps = pack('v', 2)
        .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
        .pack('vvVV', 0x0002, 5, 3, 86)
        .pack('V', 0);
    $tiff = 'II'.pack('vV', 42, 8).$ifd0.$make."\0".$gps.pack('V6', 47, 1, 22, 1, 1234, 100);
    $app1 = 'Exif'."\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}

// --- Seiten -------------------------------------------------------------------

it('shows the three account pages only to verified members', function (string $route) {
    $this->get(route($route))->assertRedirect('/anmelden');

    $this->actingAs(User::factory()->unverified()->create())->get(route($route))->assertRedirect(route('verification.notice'));

    Auth::logout();
    $this->actingAs(accountTestMember())->get(route($route))
        ->assertOk()
        ->assertSee('aria-label="Community"', false)
        ->assertSee('name="robots" content="noindex', false);
})->with(['account.show', 'account.profile', 'account.settings']);

it('uses the expected addresses', function () {
    expect(route('account.show', [], false))->toBe('/konto')
        ->and(route('account.profile', [], false))->toBe('/konto/profil')
        ->and(route('account.settings', [], false))->toBe('/konto/einstellungen');
});

it('links the overview to profile, settings and the public profile', function () {
    $this->actingAs(accountTestMember())->get('/konto')
        ->assertOk()
        ->assertSeeText('Kirk')
        ->assertSee('href="'.route('account.profile', [], false).'"', false)
        ->assertSee('href="'.route('account.settings', [], false).'"', false)
        ->assertSee('href="/mitglieder/Kirk"', false);
});

it('links navigation, user menu and home box to the account route', function () {
    $this->actingAs(accountTestMember())->get('/mitglieder')
        ->assertSee('href="/konto" class="community-nav-link"', false)
        ->assertSee('href="/konto" class="user-menu-link"', false);

    $this->get('/konto/profil')->assertSee('href="/konto" aria-current="page" class="community-nav-link"', false);
});

// --- Profil ------------------------------------------------------------------

it('saves the profile and the visibility applies to the profile page', function () {
    $user = accountTestMember();
    $this->actingAs($user);

    livewire(ProfileSettings::class)
        ->set('hobbies', 'Holodeck-Romane')
        ->set('favorite_series', 'Raumschiff Testprise')
        ->set('favorite_film', 'Der Testfilm')
        ->set('favorite_character', 'Captain Beispiel')
        ->set('favorite_music', 'Weltraumklänge')
        ->set('homepage_url', 'https://example.org/logbuch')
        ->set('homepage_name', 'Mein Logbuch')
        ->set('motto', '<b>Mutig</b> voran.')
        ->set('birthday', '1990-05-04')
        ->set('birthday_visibility', 'public')
        ->set('birthday_display', 'full')
        ->set('location', 'Testhausen')
        ->set('location_visibility', 'members')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee(ProfileSettings::SAVED_MESSAGE);

    $profile = $user->fresh()->profile;
    expect($profile->hobbies)->toBe('Holodeck-Romane')
        ->and($profile->motto)->toBe('<b>Mutig</b> voran.')
        ->and($profile->birthday->toDateString())->toBe('1990-05-04')
        ->and($profile->location_visibility)->toBe(Visibility::Members);

    Auth::logout();
    $this->get('/mitglieder/Kirk')
        ->assertOk()
        ->assertSeeText('Holodeck-Romane')
        ->assertSeeText('4. Mai 1990')
        ->assertDontSeeText('Testhausen')
        // Plain-Text: HTML wird angezeigt, nicht ausgefuehrt.
        ->assertSee('&lt;b&gt;Mutig&lt;/b&gt; voran.', false);

    $this->actingAs(User::factory()->create(['name' => 'Spock']))->get('/mitglieder/Kirk')
        ->assertSeeText('Testhausen');

    $this->actingAs($user->fresh());
    livewire(ProfileSettings::class)
        ->set('birthday_visibility', 'private')
        ->set('location_visibility', 'public')
        ->call('save')
        ->assertHasNoErrors();

    Auth::logout();
    $this->get('/mitglieder/Kirk')->assertDontSeeText('4. Mai 1990')->assertSeeText('Testhausen');
});

it('loads the stored profile into the form and stores empty fields as null', function () {
    $user = accountTestMember();
    $user->profile->update(['hobbies' => 'Schach', 'location' => 'Testhausen']);
    $this->actingAs($user);

    livewire(ProfileSettings::class)
        ->assertSet('hobbies', 'Schach')
        ->set('location', '   ')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->profile->fresh()->location)->toBeNull();
});

it('rejects a homepage that is not http or https', function (string $url) {
    $this->actingAs(accountTestMember());

    livewire(ProfileSettings::class)
        ->set('homepage_url', $url)
        ->call('save')
        ->assertHasErrors(['homepage_url']);
})->with(['javascript:alert(1)', 'ftp://example.org', 'data:text/html,x', 'example.org']);

it('enforces the length limits', function (string $field, int $max) {
    $this->actingAs(accountTestMember());

    livewire(ProfileSettings::class)->set($field, str_repeat('a', $max))->call('save')->assertHasNoErrors();
    livewire(ProfileSettings::class)->set($field, str_repeat('a', $max + 1))->call('save')->assertHasErrors([$field]);
})->with([
    ['hobbies', 500], ['motto', 500], ['favorite_series', 100], ['favorite_film', 100],
    ['favorite_character', 100], ['favorite_music', 100], ['homepage_name', 100], ['location', 100],
]);

it('rejects invalid visibilities, displays and birthdays', function (string $field, string $value) {
    $this->actingAs(accountTestMember());

    livewire(ProfileSettings::class)->set($field, $value)->call('save')->assertHasErrors([$field]);
})->with([
    ['birthday_visibility', 'alle'],
    ['location_visibility', 'freunde'],
    ['birthday_display', 'monat'],
    ['birthday', 'kein-datum'],
    ['birthday', '2999-01-01'],
    ['birthday', '1800-01-01'],
]);

// --- Avatar ------------------------------------------------------------------

it('rejects an avatar larger than 2 MB or of another type', function (UploadedFile $file) {
    Storage::fake('public');
    $user = accountTestMember();
    $this->actingAs($user);

    livewire(ProfileSettings::class)
        ->set('avatar', $file)
        ->call('saveAvatar')
        ->assertHasErrors(['avatar']);

    expect($user->fresh()->getFirstMedia('avatar'))->toBeNull();
})->with([
    'zu gross' => fn () => UploadedFile::fake()->image('gross.jpg', 400, 400)->size(3072),
    'pdf' => fn () => UploadedFile::fake()->create('datei.pdf', 10, 'application/pdf'),
    'svg' => fn () => UploadedFile::fake()->createWithContent('bild.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'zu viele Pixel' => fn () => UploadedFile::fake()->image('riesig.png', 4001, 20),
]);

it('stores a valid avatar with conversions and removes it again', function (string $name) {
    Storage::fake('public');
    $user = accountTestMember();
    $this->actingAs($user);

    $component = livewire(ProfileSettings::class)
        ->set('avatar', UploadedFile::fake()->image($name, 300, 300))
        ->call('saveAvatar')
        ->assertHasNoErrors()
        ->assertSet('avatar', null);

    $user = $user->fresh();
    expect($user->getFirstMediaUrl('avatar', 'thumb'))->not->toBe('')
        ->and($user->getFirstMedia('avatar')->hasGeneratedConversion('thumb'))->toBeTrue();

    $component->call('removeAvatar')->assertHasNoErrors();

    expect($user->fresh()->getFirstMedia('avatar'))->toBeNull();
})->with(['bild.jpg', 'bild.png', 'bild.webp']);

it('stores the original privately under a random name, only conversions are public (I2)', function (string $name) {
    Storage::fake('public');
    $user = accountTestMember();
    $this->actingAs($user);

    livewire(ProfileSettings::class)
        ->set('avatar', UploadedFile::fake()->image($name, 300, 300))
        ->call('saveAvatar')
        ->assertHasNoErrors();

    $user = $user->fresh();
    $media = $user->getFirstMedia('avatar');
    $url = ProfilePresenter::avatar($user, 'profile');

    expect($media->disk)->toBe(AvatarFiles::DISK)
        ->and($media->conversions_disk)->toBe('public')
        ->and($media->file_name)->toMatch('/^[0-9a-f]{32}\.[a-z]+$/')
        ->and($media->name)->toBe('avatar')
        ->and(Storage::disk(AvatarFiles::DISK)->exists($media->getPathRelativeToRoot()))->toBeTrue()
        ->and(Storage::disk('public')->exists($media->getPathRelativeToRoot()))->toBeFalse()
        ->and($url)->not->toBeNull()
        ->and($url)->toContain('/conversions/')
        ->and(ProfilePresenter::avatar($user, 'thumb'))->toContain('/conversions/');

    $this->get('/mitglieder/Kirk')->assertOk()->assertSee($url, false);
})->with(['bild.jpg', 'bild.png', 'bild.webp', 'bild.gif']);

it('removes exif and gps data in the public conversions (I2)', function () {
    Storage::fake('public');
    $user = accountTestMember();
    $this->actingAs($user);

    livewire(ProfileSettings::class)
        ->set('avatar', UploadedFile::fake()->createWithContent('foto.jpg', accountTestJpegWithGps()))
        ->call('saveAvatar')
        ->assertHasNoErrors();

    $media = $user->fresh()->getFirstMedia('avatar');
    $original = Storage::disk(AvatarFiles::DISK)->path($media->getPathRelativeToRoot());

    // The fixture really carries GPS data, the original keeps it (private).
    expect(exif_read_data($original)['GPSLatitudeRef'] ?? null)->toBe('N');

    foreach (['thumb', 'profile'] as $conversion) {
        $bytes = Storage::disk('public')->get($media->getPathRelativeToRoot($conversion));
        expect($bytes)->not->toBeNull()
            ->and($bytes)->not->toContain('Exif')
            ->and($bytes)->not->toContain('STVC-EXIF-MARKER');
    }
});

// --- E-Mail ------------------------------------------------------------------

it('changes the email only after the new address confirms it', function () {
    Notification::fake();
    $user = accountTestMember();

    accountTestSettings($user)
        ->set('new_email', ' Neu@Example.test ')
        ->set('email_password', 'password')
        ->call('changeEmail')
        ->assertHasNoErrors()
        ->assertSee(AccountSettings::EMAIL_SENT_MESSAGE)
        ->assertSet('email_password', '');

    // Bis zur Bestaetigung gilt die alte Adresse.
    expect($user->fresh()->email)->toBe('kirk@example.test');

    $url = null;
    Notification::assertSentOnDemand(ConfirmNewEmail::class, function (ConfirmNewEmail $notification, array $channels, AnonymousNotifiable $notifiable) use (&$url) {
        $url = $notification->url;

        return $notifiable->routes['mail'] === 'neu@example.test';
    });

    $this->get($url)->assertRedirect(route('account.settings'));

    expect($user->fresh()->email)->toBe('neu@example.test')
        ->and($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(session('status'))->toBe(AccountSettings::EMAIL_CHANGED_MESSAGE);

    // Der Link gilt nur einmal (an die damalige Adresse gebunden).
    $this->get($url)->assertRedirect(route('account.settings'));
    expect(session('status'))->toBe(AccountSettings::EMAIL_LINK_INVALID_MESSAGE);
});

it('answers a taken address exactly like a free one and tells its owner', function () {
    Notification::fake();
    $owner = User::factory()->create(['name' => 'Spock', 'email' => 'spock@example.test']);
    $user = accountTestMember();

    accountTestSettings($user)
        ->set('new_email', 'spock@example.test')
        ->set('email_password', 'password')
        ->call('changeEmail')
        ->assertHasNoErrors()
        ->assertSee(AccountSettings::EMAIL_SENT_MESSAGE);

    Notification::assertNotSentTo(new AnonymousNotifiable, ConfirmNewEmail::class);
    Notification::assertSentOnDemandTimes(ConfirmNewEmail::class, 0);
    Notification::assertSentTo($owner, EmailChangeAttemptForExistingEmail::class);
    expect($user->fresh()->email)->toBe('kirk@example.test');
});

it('queues all email change mails', function () {
    expect(new ConfirmNewEmail('https://example.test'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new EmailChangeAttemptForExistingEmail)->toBeInstanceOf(ShouldQueue::class)
        ->and(new EmailChangedNotice('n***@e***.test'))->toBeInstanceOf(ShouldQueue::class);
});

it('tells the old address about a confirmed change with the new one masked (P11)', function () {
    Notification::fake();
    $user = accountTestMember();

    accountTestSettings($user)->set('new_email', 'neu@beispiel.de')->set('email_password', 'password')->call('changeEmail');

    // Vor der Bestaetigung noch kein Hinweis an die alte Adresse.
    Notification::assertSentOnDemandTimes(EmailChangedNotice::class, 0);

    $url = null;
    Notification::assertSentOnDemand(ConfirmNewEmail::class, function (ConfirmNewEmail $n) use (&$url) {
        $url = $n->url;

        return true;
    });

    $this->get($url)->assertRedirect(route('account.settings'));

    Notification::assertSentOnDemand(EmailChangedNotice::class, function (EmailChangedNotice $notice, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $notice->toMail($notifiable);
        $text = implode(' ', [...$mail->introLines, ...$mail->outroLines]);

        return $notifiable->routes['mail'] === 'kirk@example.test'
            && $notice->maskedEmail === 'n***@b***.de'
            && str_contains($text, 'n***@b***.de')
            && ! str_contains($text, 'neu@beispiel.de')
            && str_contains($text, 'Warst du das nicht? Wende dich an')
            && $mail->actionUrl === route('pages.show', 'kontakt');
    });
});

it('masks email addresses', function (string $email, string $masked) {
    expect(EmailChangedNotice::mask($email))->toBe($masked);
})->with([
    ['kirk@beispiel.de', 'k***@b***.de'],
    ['a@b.co.uk', 'a***@b***.uk'],
    ['spock@localhost', 's***@l***'],
]);

it('needs the current password and a different valid address to change the email', function (string $email, string $password, string $field) {
    Notification::fake();

    accountTestSettings(accountTestMember())
        ->set('new_email', $email)
        ->set('email_password', $password)
        ->call('changeEmail')
        ->assertHasErrors([$field]);

    Notification::assertNothingSent();
})->with([
    'falsches Passwort' => ['neu@example.test', 'falsch', 'email_password'],
    'ungueltig' => ['keine-adresse', 'password', 'new_email'],
    'gleiche Adresse' => ['KIRK@example.test', 'password', 'new_email'],
]);

it('rejects a confirmation link of another account, a tampered and an expired one', function (string $case) {
    Notification::fake();
    $user = accountTestMember();

    accountTestSettings($user)->set('new_email', 'neu@example.test')->set('email_password', 'password')->call('changeEmail');

    $url = null;
    Notification::assertSentOnDemand(ConfirmNewEmail::class, function (ConfirmNewEmail $n) use (&$url) {
        $url = $n->url;

        return true;
    });

    match ($case) {
        'other account' => $this->actingAs(User::factory()->create(['name' => 'Spock'])),
        'tampered' => $url = str_replace('token=', 'token=x', $url),
        'expired' => $this->travel(61)->minutes(),
    };

    $this->get($url)->assertRedirect(route('account.settings'));

    expect(session('status'))->toBe(AccountSettings::EMAIL_LINK_INVALID_MESSAGE)
        ->and($user->fresh()->email)->toBe('kirk@example.test');
})->with(['other account', 'tampered', 'expired']);

it('does not take over an address that was registered in the meantime', function () {
    Notification::fake();
    $user = accountTestMember();

    accountTestSettings($user)->set('new_email', 'neu@example.test')->set('email_password', 'password')->call('changeEmail');

    $url = null;
    Notification::assertSentOnDemand(ConfirmNewEmail::class, function (ConfirmNewEmail $n) use (&$url) {
        $url = $n->url;

        return true;
    });

    User::factory()->create(['name' => 'Spock', 'email' => 'neu@example.test']);

    $this->get($url)->assertRedirect(route('account.settings'));
    expect($user->fresh()->email)->toBe('kirk@example.test');
});

// --- Passwort ----------------------------------------------------------------

it('deletes open reset and reclaim tokens when the password changes', function (string $broker) {
    $user = accountTestMember();
    $token = Password::broker($broker)->createToken($user);

    accountTestSettings($user)
        ->set('current_password', 'password')
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('changePassword')
        ->assertHasNoErrors();

    expect(Password::broker($broker)->tokenExists($user->fresh(), $token))->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('email', 'kirk@example.test')->count())->toBe(0);
})->with(['users', 'reclaim']);

it('deletes open reset and reclaim tokens when the account is anonymized', function (string $broker) {
    Event::fake([MemberAnonymized::class]);
    $user = accountTestMember();
    Password::broker($broker)->createToken($user);

    app(AnonymizeMember::class)->handle($user);

    expect(DB::table('password_reset_tokens')->where('email', 'kirk@example.test')->count())->toBe(0);
})->with(['users', 'reclaim']);

it('changes the password with the current one, keeps this session and ends the others', function () {
    $user = accountTestMember();
    $oldHash = $user->password;
    $oldToken = $user->remember_token;

    accountTestSettings($user)
        ->set('current_password', 'falsch')
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('changePassword')
        ->assertHasErrors(['current_password']);

    expect($user->fresh()->password)->toBe($oldHash);

    livewire(AccountSettings::class)
        ->set('current_password', 'password')
        ->set('password', 'neues-passwort-123')
        ->set('password_confirmation', 'neues-passwort-123')
        ->call('changePassword')
        ->assertHasNoErrors()
        ->assertSee(AccountSettings::PASSWORD_CHANGED_MESSAGE);

    $user = $user->fresh();
    expect(Hash::check('neues-passwort-123', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe($oldToken)
        ->and(session('password_hash_web'))->toBe(accountTestPasswordHash($user->password));

    // Diese Session (mit dem neu gespeicherten Hash) bleibt angemeldet ...
    $login = [Auth::guard('web')->getName() => $user->id, 'password_hash_web' => session('password_hash_web')];
    session()->flush();
    Auth::forgetGuards();
    $this->withSession($login)->get('/konto')->assertOk();
    $this->assertAuthenticatedAs($user);

    // ... eine andere Session (alter Passwort-Hash) nicht.
    session()->flush();
    Auth::forgetGuards();
    $this->withSession([Auth::guard('web')->getName() => $user->id, 'password_hash_web' => accountTestPasswordHash($oldHash)])
        ->get('/konto')
        ->assertRedirect('/anmelden');
    $this->assertGuest();
});

it('validates the new password', function () {
    accountTestSettings(accountTestMember())
        ->set('current_password', 'password')
        ->set('password', 'kurz')
        ->set('password_confirmation', 'kurz')
        ->call('changePassword')
        ->assertHasErrors(['password']);
});

it('limits wrong password attempts per account', function () {
    $component = accountTestSettings(accountTestMember());

    foreach (range(1, AccountSettings::MAX_PASSWORD_ATTEMPTS) as $attempt) {
        $component->set('current_password', 'falsch')->set('password', 'neues-passwort-123')->set('password_confirmation', 'neues-passwort-123')
            ->call('changePassword')->assertHasErrors(['current_password']);
    }

    $component->set('current_password', 'password')->call('changePassword')
        ->assertHasErrors(['current_password'])
        ->assertSee('Zu viele Versuche');
});

// --- Konto loeschen ------------------------------------------------------------

it('does nothing with a wrong nickname or password', function (string $nickname, string $password, string $field) {
    Event::fake([MemberAnonymized::class]);
    $user = accountTestMember();

    accountTestSettings($user)
        ->set('delete_nickname', $nickname)
        ->set('delete_password', $password)
        ->call('deleteAccount')
        ->assertHasErrors([$field])
        ->assertNoRedirect();

    expect($user->fresh()->anonymized_at)->toBeNull()
        ->and($user->fresh()->email)->toBe('kirk@example.test');
    Event::assertNotDispatched(MemberAnonymized::class);
    $this->assertAuthenticatedAs($user);
})->with([
    'falscher Nickname' => ['Spock', 'password', 'delete_nickname'],
    'leerer Nickname' => ['', 'password', 'delete_nickname'],
    'falsches Passwort' => ['Kirk', 'falsch', 'delete_password'],
]);

it('anonymizes the account, logs out and blocks the old login', function () {
    Event::fake([MemberAnonymized::class]);
    Storage::fake('public');
    $user = accountTestMember(['pending_roles' => ['moderator']]);
    $user->profile->update(['hobbies' => 'Schach', 'location' => 'Testhausen']);
    $user->assignRole(Role::findOrCreate('moderator', 'web'));
    $user->addMedia(UploadedFile::fake()->image('avatar.jpg', 120, 120))->toMediaCollection('avatar');

    accountTestSettings($user)
        ->set('delete_nickname', 'Kirk')
        ->set('delete_password', 'password')
        ->call('deleteAccount')
        ->assertHasNoErrors()
        ->assertRedirect(route('home'));

    $user = $user->fresh();
    expect($user->anonymized_at)->not->toBeNull()
        ->and($user->name)->toBe("geloescht-{$user->id}")
        ->and($user->email)->toBeNull()
        ->and($user->password)->toBeNull()
        ->and($user->remember_token)->toBeNull()
        ->and($user->pending_roles)->toBeNull()
        ->and($user->roles)->toBeEmpty()
        ->and($user->profile)->toBeNull()
        ->and($user->getFirstMedia('avatar'))->toBeNull()
        ->and(session('status'))->toBe(AccountSettings::DELETED_MESSAGE);

    $this->assertGuest();
    Event::assertDispatched(MemberAnonymized::class, fn (MemberAnonymized $event) => $event->user->is($user));

    $this->get('/')->assertSeeText(AccountSettings::DELETED_MESSAGE);
    $this->get('/mitglieder/Kirk')->assertNotFound();

    foreach (['Kirk', 'kirk@example.test'] as $identifier) {
        livewire(Login::class)
            ->set('identifier', $identifier)
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors(['identifier']);
    }
    $this->assertGuest();
});

it('removes the avatar file and its conversions from the disk', function () {
    Storage::fake('public');
    $user = accountTestMember();
    $user->addMedia(UploadedFile::fake()->image('avatar.jpg', 300, 300))->toMediaCollection('avatar');
    $media = $user->getFirstMedia('avatar');

    expect(Storage::disk(AvatarFiles::DISK)->exists($media->getPathRelativeToRoot()))->toBeTrue()
        ->and(Storage::disk('public')->exists($media->getPathRelativeToRoot('thumb')))->toBeTrue()
        ->and(Storage::disk('public')->exists($media->getPathRelativeToRoot('profile')))->toBeTrue();

    app(AnonymizeMember::class)->handle($user);

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk(AvatarFiles::DISK)->allFiles())->toBe([]);
});

it('keeps avatar and data when a listener rolls the anonymization back', function () {
    Storage::fake('public');
    $user = accountTestMember();
    $user->addMedia(UploadedFile::fake()->image('avatar.jpg', 300, 300))->toMediaCollection('avatar');
    $media = $user->getFirstMedia('avatar');
    $path = $media->getPathRelativeToRoot();

    Event::listen(MemberAnonymized::class, fn () => throw new RuntimeException('Listener fehlgeschlagen'));

    expect(fn () => app(AnonymizeMember::class)->handle($user))->toThrow(RuntimeException::class);

    $user = User::query()->find($user->id);
    expect($user->anonymized_at)->toBeNull()
        ->and($user->getFirstMedia('avatar'))->not->toBeNull()
        ->and(Storage::disk($media->disk)->exists($path))->toBeTrue();
});

it('does not let team accounts delete themselves (P12)', function () {
    Event::fake([MemberAnonymized::class]);
    $user = accountTestMember();
    $user->assignRole(Role::findOrCreate('redakteur', 'web'));

    accountTestSettings($user)
        ->assertSee('Bitte wende dich an die Administration')
        ->assertDontSee('data-test="delete-submit"', false)
        ->set('delete_nickname', 'Kirk')
        ->set('delete_password', 'password')
        ->call('deleteAccount')
        ->assertForbidden();

    expect($user->fresh()->anonymized_at)->toBeNull();
    Event::assertNotDispatched(MemberAnonymized::class);
    $this->assertAuthenticatedAs($user);
});

it('ends every other session of an anonymized member', function () {
    $user = accountTestMember();
    $session = [Auth::guard('web')->getName() => $user->id, 'password_hash_web' => accountTestPasswordHash($user->password)];

    $this->withSession($session)->get('/konto')->assertOk();

    app(AnonymizeMember::class)->handle($user->fresh());

    session()->flush();
    Auth::forgetGuards();
    $this->withSession($session)->get('/konto')->assertRedirect('/anmelden');
    $this->assertGuest();

    // Auch kein Wiederanmelden ueber das Remember-Cookie oder den Provider.
    expect(Auth::getProvider()->retrieveById($user->id))->toBeNull();
});

it('frees the old nickname and email for a new registration', function () {
    $user = accountTestMember();
    app(AnonymizeMember::class)->handle($user);

    expect(User::query()->where('email', 'kirk@example.test')->exists())->toBeFalse()
        ->and(User::query()->where('name', 'Kirk')->exists())->toBeFalse();
});

it('reserves the nickname pattern of deleted accounts at registration', function () {
    $this->travel(-10)->seconds();
    $component = livewire(Register::class);
    $this->travel(10)->seconds();

    $component->set('name', 'Geloescht-12')
        ->set('email', 'neu@example.test')
        ->set('password', 'passwort-1234')
        ->set('password_confirmation', 'passwort-1234')
        ->call('register')
        ->assertHasErrors(['name']);
});

it('removes the awards of an anonymized member', function () {
    $user = User::factory()->create();
    $user->awards()->attach(Award::query()->create(['key' => 'anon_test', 'name' => 'Anon']));

    app(AnonymizeMember::class)->handle($user);

    expect($user->awards()->count())->toBe(0);
});
