<?php

namespace App\Livewire\Auth;

use App\Members\InvisibleCharacters;
use App\Members\LoginThrottleKey;
use App\View\PageMeta;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Member login with nickname or email. Every failure, also for legacy accounts
 * without password, gets the same message; the page always points to reclaiming.
 */
class Login extends Component
{
    public const FAILED_MESSAGE = 'Nickname/E-Mail oder Passwort falsch.';

    public const MAX_ATTEMPTS = 5;

    /** Failed logins per IP across all identifiers, against wide guessing. */
    public const MAX_IP_ATTEMPTS = 20;

    public const IP_DECAY_SECONDS = 600;

    /**
     * Ruling P8: checked when no password hash exists (unknown identifier, legacy
     * account), so every failed login costs the same bcrypt time.
     */
    public const DUMMY_HASH = '$2y$12$sLqSsjrfbtdQ1qApSaU4F.7DV/hVU5Xpqpb0OYvIkH4gFKA7y7uYO';

    public string $identifier = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate(
            ['identifier' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255']],
            ['identifier.required' => 'Bitte gib deinen Nickname oder deine E-Mail-Adresse ein.', 'password.required' => 'Bitte gib dein Passwort ein.', '*.max' => self::FAILED_MESSAGE],
        );

        $ip = (string) request()->ip();
        $identifier = trim($this->identifier);

        // Limits depend on the identifier as typed (folded like the database compares it)
        // and on the IP only, never on whether an account exists: spelling variants share
        // one key, and the lockout reveals nothing about registered addresses (I3).
        $limits = [
            'member-login:'.LoginThrottleKey::for($identifier).'|'.$ip => [self::MAX_ATTEMPTS, 60],
            'member-login-ip:'.$ip => [self::MAX_IP_ATTEMPTS, self::IP_DECAY_SECONDS],
        ];

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                event(new Lockout(request()));

                throw ValidationException::withMessages([
                    'identifier' => 'Zu viele Anmeldeversuche. Bitte versuche es in '.RateLimiter::availableIn($key).' Sekunden erneut.',
                ]);
            }
        }

        // Invisible characters are never part of a valid identifier: same generic failure.
        $candidate = InvisibleCharacters::contains($identifier) ? null : $this->candidate($identifier);

        // Legacy accounts have no password (null), despite the contract's string type.
        $hasPassword = $candidate !== null && filled($candidate->getAuthPassword());

        if (! $hasPassword) {
            // Ruling P8: same bcrypt time as a real check.
            Hash::check($this->password, self::DUMMY_HASH);
        }

        if (! $hasPassword || ! Auth::attempt($this->credentials($identifier), $this->remember)) {
            foreach ($limits as $key => [, $decay]) {
                RateLimiter::hit($key, $decay);
            }
            $this->reset('password');

            throw ValidationException::withMessages(['identifier' => self::FAILED_MESSAGE]);
        }

        // The IP counter stays: one valid account must not reset wide guessing.
        RateLimiter::clear(array_key_first($limits));
        session()->regenerate();

        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();

        $this->redirectIntended('/');
    }

    private function candidate(string $identifier): ?Authenticatable
    {
        return Auth::getProvider()->retrieveByCredentials($this->credentials($identifier));
    }

    /**
     * @return array<int|string, mixed>
     */
    private function credentials(string $identifier): array
    {
        return [
            fn (Builder $query) => $query->whereNull('anonymized_at')
                ->where(fn (Builder $q) => $q->where('email', $identifier)->orWhere('name', $identifier)),
            'password' => $this->password,
        ];
    }

    public function render(): View
    {
        return view('livewire.auth.login')->layout('components.layouts.site', [
            'meta' => new PageMeta(
                title: 'Anmelden',
                description: 'Melde dich mit deinem Nickname oder deiner E-Mail-Adresse beim STVC an.',
                index: false,
            ),
        ]);
    }
}
