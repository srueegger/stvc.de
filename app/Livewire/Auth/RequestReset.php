<?php

namespace App\Livewire\Auth;

use App\Members\InvisibleCharacters;
use App\Models\User;
use App\Notifications\ReclaimAccountNotification;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * One page for "Konto zurückholen" and "Passwort vergessen": nickname or email.
 * The answer is always the same, whether an account exists, has an address or not.
 */
class RequestReset extends Component
{
    public const SENT_MESSAGE = 'Wenn ein Konto dazu existiert, haben wir eine E-Mail geschickt.';

    public const MAX_ATTEMPTS = 3;

    public const DECAY_SECONDS = 600;

    public string $identifier = '';

    public bool $sent = false;

    public function send(): void
    {
        $this->validate(
            ['identifier' => ['required', 'string', 'max:255']],
            ['identifier.required' => 'Bitte gib deinen Nickname oder deine E-Mail-Adresse ein.', 'identifier.max' => 'Bitte gib deinen Nickname oder deine E-Mail-Adresse ein.'],
        );

        $identifier = trim($this->identifier);

        // Normalized like the login key: invisible characters and case give no fresh attempts.
        $key = 'member-reset:'.InvisibleCharacters::throttleKey($identifier).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                'identifier' => "Zu viele Anfragen. Bitte versuche es in {$minutes} Minuten erneut.",
            ]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $user = InvisibleCharacters::contains($identifier) ? null : $this->find($identifier);

        $broker = $user !== null && filled($user->email) ? ResetPassword::brokerFor($user) : null;

        // Silent limit per account (broker throttle): at most one mail per few minutes, and an
        // unused link, e.g. an invitation, stays valid meanwhile. The answer does not change.
        if ($user !== null && $broker !== null && ! $broker->getRepository()->recentlyCreatedToken($user)) {
            // Creating the token hashes it (bcrypt); the mail is queued.
            $token = $broker->createToken($user);

            $user->isLegacyUnclaimed()
                ? $user->notify(new ReclaimAccountNotification($token))
                : $user->sendPasswordResetNotification($token);
        } else {
            // Same bcrypt time as a real token, so the answer time reveals nothing.
            Hash::make(Str::random(64));
        }

        $this->reset('identifier');
        $this->sent = true;
    }

    /**
     * Email first: legacy nicknames may contain "@" and match another account's address.
     */
    private function find(string $identifier): ?User
    {
        $query = fn () => User::query()->whereNull('anonymized_at');

        return $query()->where('email', $identifier)->first()
            ?? $query()->where('name', $identifier)->first();
    }

    public function render(): View
    {
        return view('livewire.auth.request-reset')->layout('components.layouts.site', [
            'meta' => new PageMeta(
                title: 'Konto zurückholen',
                description: 'Hol dein altes STVC-Konto zurück oder setze ein neues Passwort.',
                index: false,
            ),
        ]);
    }
}
