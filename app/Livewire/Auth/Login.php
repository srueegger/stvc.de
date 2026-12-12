<?php

namespace App\Livewire\Auth;

use App\View\PageMeta;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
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

        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout(request()));

            throw ValidationException::withMessages([
                'identifier' => 'Zu viele Anmeldeversuche. Bitte versuche es in '.RateLimiter::availableIn($key).' Sekunden erneut.',
            ]);
        }

        $identifier = trim($this->identifier);
        $credentials = [
            fn (Builder $query) => $query->whereNull('anonymized_at')
                ->where(fn (Builder $q) => $q->where('email', $identifier)->orWhere('name', $identifier)),
            'password' => $this->password,
        ];

        $candidate = Auth::getProvider()->retrieveByCredentials($credentials);

        // Legacy accounts have no password (null), despite the contract's string type.
        $hasPassword = $candidate !== null && filled($candidate->getAuthPassword());

        if (! $hasPassword) {
            Hash::check($this->password, self::DUMMY_HASH);
        }

        if (! $hasPassword || ! Auth::attempt($credentials, $this->remember)) {
            RateLimiter::hit($key, 60);
            $this->reset('password');

            throw ValidationException::withMessages(['identifier' => self::FAILED_MESSAGE]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();

        $this->redirectIntended('/');
    }

    private function throttleKey(): string
    {
        return 'member-login:'.Str::transliterate(Str::lower(trim($this->identifier))).'|'.request()->ip();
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
