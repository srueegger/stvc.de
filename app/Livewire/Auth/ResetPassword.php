<?php

namespace App\Livewire\Auth;

use App\Members\ClaimAccount;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    /** Submits of the form per IP and minute (the page itself: route throttle). */
    public const MAX_SUBMITS_PER_MINUTE = 10;

    public static function brokerName(User $user): string
    {
        return $user->isLegacyUnclaimed() ? 'reclaim' : 'users';
    }

    public static function brokerFor(User $user): PasswordBroker
    {
        $broker = Password::broker(self::brokerName($user));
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
        $key = 'member-reset-submit:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_SUBMITS_PER_MINUTE)) {
            throw ValidationException::withMessages([
                'password' => 'Zu viele Versuche. Bitte versuche es in '.RateLimiter::availableIn($key).' Sekunden erneut.',
            ]);
        }

        RateLimiter::hit($key, 60);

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
     * Exactly one bcrypt comparison in every case (unknown address, no token row,
     * expired row, wrong token), so the answer time reveals no registered address.
     */
    private function user(): ?User
    {
        $user = $this->email === '' ? null : User::query()->where('email', $this->email)->whereNull('anonymized_at')->first();
        $broker = $user === null ? null : (array) config('auth.passwords.'.self::brokerName($user));

        $record = $user === null ? null : DB::table((string) $broker['table'])
            ->where('email', $user->getEmailForPasswordReset())
            ->first();

        $matches = Hash::check($this->token, is_string($record?->token) ? $record->token : Login::DUMMY_HASH);

        if (! $matches || $user === null || $record === null) {
            return null;
        }

        $expired = Carbon::parse((string) $record->created_at)->addMinutes((int) $broker['expire'])->isPast();

        return $expired ? null : $user;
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
