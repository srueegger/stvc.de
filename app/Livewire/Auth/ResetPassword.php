<?php

namespace App\Livewire\Auth;

use App\Members\ClaimAccount;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Sets the new password from a reset or reclaim link, claims the account and logs in.
 * Unreclaimed legacy accounts are checked by the broker `reclaim` (7 days), all
 * others by `users` (60 minutes); both share the token table.
 */
class ResetPassword extends Component
{
    public const SUCCESS_MESSAGE = 'Willkommen zurück! Dein neues Passwort ist gesetzt.';

    public const INVALID_MESSAGE = 'Dieser Link ist ungültig oder abgelaufen. Fordere einfach einen neuen an.';

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $valid = false;

    public static function brokerFor(User $user): PasswordBroker
    {
        $broker = Password::broker($user->isLegacyUnclaimed() ? 'reclaim' : 'users');
        assert($broker instanceof PasswordBroker);

        return $broker;
    }

    /**
     * Link in the mails. The address identifies the token row, like Laravel's own reset link.
     */
    public static function url(string $token, User $user): string
    {
        return route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
    }

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = Str::limit(trim((string) request()->query('email', '')), 255, '');
        $this->valid = $this->user() !== null;
    }

    public function resetPassword(ClaimAccount $claim): void
    {
        // Checked again on submit: the token may have expired since the page was opened.
        $user = $this->user();

        if ($user === null) {
            $this->valid = false;
            $this->reset('password', 'password_confirmation');

            return;
        }

        $this->validate(
            ['password' => ['required', 'string', 'min:10', 'max:255', 'confirmed']],
            [
                'password.required' => 'Bitte wähle ein Passwort.',
                'password.min' => 'Das Passwort muss mindestens 10 Zeichen lang sein.',
                'password.max' => 'Das Passwort darf höchstens 255 Zeichen lang sein.',
                'password.confirmed' => 'Die beiden Passwörter stimmen nicht überein.',
            ],
        );

        $claim->handle($user, $this->password);
        $user->setRememberToken(Str::random(60));
        $user->save();
        self::brokerFor($user)->deleteToken($user);

        event(new PasswordReset($user));

        Auth::login($user);
        session()->regenerate();
        session()->flash('status', self::SUCCESS_MESSAGE);

        // Startseite, bis es die Konto-Uebersicht gibt (Task 7: /konto).
        $this->redirect('/');
    }

    /**
     * The account behind a valid, unexpired token; null for every other case.
     */
    private function user(): ?User
    {
        $user = $this->email === '' ? null : User::query()->where('email', $this->email)->whereNull('anonymized_at')->first();

        if ($user === null) {
            // Same bcrypt time as a token check.
            Hash::check($this->token, Login::DUMMY_HASH);

            return null;
        }

        return self::brokerFor($user)->tokenExists($user, $this->token) ? $user : null;
    }

    public function render(): View
    {
        return view('livewire.auth.reset-password')->layout('components.layouts.site', [
            'meta' => new PageMeta(
                title: 'Neues Passwort setzen',
                description: 'Setze ein neues Passwort für dein STVC-Konto.',
                index: false,
            ),
        ]);
    }
}
