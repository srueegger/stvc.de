<?php

namespace App\Livewire\Account;

use App\Forum\Actions\AnonymizeOwnPosts;
use App\Http\Controllers\Account\AccountController;
use App\Livewire\Auth\Login;
use App\Members\AnonymizeMember;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChangeAttemptForExistingEmail;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Forum mails, email, password, anonymizing the own forum posts and deleting the account.
 * Every action except the mail switch needs the current password; wrong passwords count per
 * account against a common limit.
 */
class AccountSettings extends Component
{
    public const EMAIL_SENT_MESSAGE = 'Wir haben einen Bestätigungslink an die neue Adresse geschickt. Bis du ihn öffnest, bleibt deine bisherige Adresse aktiv.';

    public const EMAIL_CHANGED_MESSAGE = 'Deine neue E-Mail-Adresse ist bestätigt und ab sofort aktiv.';

    public const EMAIL_LINK_INVALID_MESSAGE = 'Dieser Bestätigungslink ist ungültig oder abgelaufen. Fordere hier einen neuen an.';

    public const PASSWORD_CHANGED_MESSAGE = 'Dein Passwort ist geändert. Andere Geräte sind abgemeldet.';

    public const FORUM_NOTIFICATIONS_ON_MESSAGE = 'Du bekommst wieder E-Mails zu neuen Antworten in abonnierten Themen.';

    public const FORUM_NOTIFICATIONS_OFF_MESSAGE = 'Du bekommst keine E-Mails mehr zu neuen Antworten in abonnierten Themen.';

    public const POSTS_ANONYMIZED_MESSAGE = 'Deine bisherigen Forenbeiträge und Themen zeigen jetzt „Anonymes Mitglied“. Neue Beiträge erscheinen wieder unter deinem Nickname.';

    public const DELETED_MESSAGE = 'Dein Konto ist gelöscht. Danke, dass du dabei warst.';

    public const WRONG_PASSWORD = 'Das Passwort stimmt nicht.';

    public const MAX_PASSWORD_ATTEMPTS = 5;

    public const MAX_EMAIL_CHANGES_PER_HOUR = 3;

    public string $new_email = '';

    public string $email_password = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $anonymize_password = '';

    public string $delete_nickname = '';

    public string $delete_password = '';

    public ?string $notice = null;

    /** E-Mail bei neuen Antworten in abonnierten Themen (users.forum_notifications). */
    public bool $forum_notifications = true;

    public function mount(): void
    {
        $this->forum_notifications = (bool) $this->user()->forum_notifications;
    }

    /** Saved on change, without password: it only switches mails of the own account. */
    public function updatedForumNotifications(): void
    {
        $user = $this->user();
        $user->forceFill(['forum_notifications' => $this->forum_notifications])->save();

        $this->notice = $this->forum_notifications ? self::FORUM_NOTIFICATIONS_ON_MESSAGE : self::FORUM_NOTIFICATIONS_OFF_MESSAGE;
    }

    public function changeEmail(): void
    {
        $this->notice = null;
        $user = $this->user();
        $this->new_email = Str::lower(trim($this->new_email));

        $this->validate(
            [
                'new_email' => ['required', 'string', 'email', 'max:255', Rule::notIn([Str::lower((string) $user->email)])],
                'email_password' => ['required', 'string', 'max:255'],
            ],
            [
                'new_email.required' => 'Bitte gib die neue E-Mail-Adresse ein.',
                'new_email.email' => 'Bitte gib eine gültige E-Mail-Adresse ein.',
                'new_email.max' => 'Bitte gib eine gültige E-Mail-Adresse ein.',
                'new_email.not_in' => 'Das ist schon deine aktuelle Adresse.',
                'email_password.required' => 'Bitte gib dein aktuelles Passwort ein.',
                'email_password.max' => self::WRONG_PASSWORD,
            ],
        );

        $this->checkPassword('email_password', $this->email_password);

        $key = 'account-email-change:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, self::MAX_EMAIL_CHANGES_PER_HOUR)) {
            throw ValidationException::withMessages([
                'new_email' => 'Zu viele Änderungen. Bitte versuche es in '.(int) ceil(RateLimiter::availableIn($key) / 60).' Minuten erneut.',
            ]);
        }
        RateLimiter::hit($key, 3600);

        // Same answer for a free and a taken address; both mails are queued (same time).
        $url = AccountController::emailConfirmationUrl($user, $this->new_email);
        $owner = User::query()->where('email', $this->new_email)->first();

        if ($owner === null) {
            Notification::route('mail', $this->new_email)->notify(new ConfirmNewEmail($url));
        } elseif (! $owner->isAnonymized()) {
            $owner->notify(new EmailChangeAttemptForExistingEmail);
        }

        $this->reset('new_email', 'email_password');
        $this->notice = self::EMAIL_SENT_MESSAGE;
    }

    public function changePassword(): void
    {
        $this->notice = null;

        $this->validate(
            [
                'current_password' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:10', 'max:255', 'confirmed'],
            ],
            [
                'current_password.required' => 'Bitte gib dein aktuelles Passwort ein.',
                'current_password.max' => self::WRONG_PASSWORD,
                'password.required' => 'Bitte wähle ein neues Passwort.',
                'password.min' => 'Das Passwort muss mindestens 10 Zeichen lang sein.',
                'password.max' => 'Das Passwort darf höchstens 255 Zeichen lang sein.',
                'password.confirmed' => 'Die beiden Passwörter stimmen nicht überein.',
            ],
        );

        $this->checkPassword('current_password', $this->current_password);

        $user = $this->user();
        $user->password = $this->password;
        $user->setRememberToken(Str::random(60));
        $user->save();
        $user->deletePasswordResetTokens();

        // AuthenticateSession compares the session's hash with the account's: other
        // sessions end, this one gets the new hash and stays signed in. A remember
        // cookie of this device is renewed with the new token.
        $guard = Auth::guard('web');
        $guard->logoutOtherDevices($this->password);
        session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->notice = self::PASSWORD_CHANGED_MESSAGE;
    }

    /** Only verified members: the author block of the own posts shows "Anonymes Mitglied". */
    public function anonymizeForumPosts(AnonymizeOwnPosts $anonymize): void
    {
        $this->notice = null;
        $user = $this->user();

        abort_unless($user->isVerifiedMember(), 403);

        $this->validate(
            ['anonymize_password' => ['required', 'string', 'max:255']],
            [
                'anonymize_password.required' => 'Bitte gib dein Passwort ein.',
                'anonymize_password.max' => self::WRONG_PASSWORD,
            ],
        );

        $this->checkPassword('anonymize_password', $this->anonymize_password);

        $anonymize->handle($user);

        $this->reset('anonymize_password');
        $this->notice = self::POSTS_ANONYMIZED_MESSAGE;
    }

    public function deleteAccount(AnonymizeMember $anonymize): void
    {
        $this->notice = null;
        $user = $this->user();

        // Ruling P12: team accounts are deleted only by the administration (backend).
        abort_if($user->isTeamMember(), 403);

        $this->validate(
            [
                'delete_nickname' => ['required', 'string', 'max:255'],
                'delete_password' => ['required', 'string', 'max:255'],
            ],
            [
                'delete_nickname.required' => 'Bitte tippe deinen Nickname zur Bestätigung ein.',
                'delete_nickname.max' => 'Der Nickname stimmt nicht.',
                'delete_password.required' => 'Bitte gib dein Passwort ein.',
                'delete_password.max' => self::WRONG_PASSWORD,
            ],
        );

        // Exact nickname as confirmation, only surrounding spaces are ignored.
        if (trim($this->delete_nickname) !== $user->name) {
            throw ValidationException::withMessages(['delete_nickname' => 'Der Nickname stimmt nicht. Tippe ihn genau so ein, wie er oben steht.']);
        }

        $this->checkPassword('delete_password', $this->delete_password);

        $anonymize->handle($user);

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash('status', self::DELETED_MESSAGE);

        $this->redirect(route('home', absolute: false));
    }

    /**
     * Wrong current passwords count per account (all password forms together).
     */
    private function checkPassword(string $field, string $password): void
    {
        $key = 'account-password:'.$this->user()->getKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_PASSWORD_ATTEMPTS)) {
            throw ValidationException::withMessages([
                $field => 'Zu viele Versuche. Bitte versuche es in '.RateLimiter::availableIn($key).' Sekunden erneut.',
            ]);
        }

        $hash = $this->user()->getAuthPassword();

        if (! Hash::check($password, filled($hash) ? $hash : Login::DUMMY_HASH) || blank($hash)) {
            RateLimiter::hit($key, 60);
            $this->reset($field);

            throw ValidationException::withMessages([$field => self::WRONG_PASSWORD]);
        }

        RateLimiter::clear($key);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public function render(): View
    {
        return view('livewire.account.account-settings', [
            'user' => $this->user(),
        ])->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: 'Kontoeinstellungen',
                description: 'Benachrichtigungen, E-Mail-Adresse, Passwort, Forenbeiträge anonymisieren und Konto löschen.',
                index: false,
            ),
        ]);
    }
}
