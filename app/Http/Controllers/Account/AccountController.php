<?php

namespace App\Http\Controllers\Account;

use App\Livewire\Account\AccountSettings;
use App\Models\User;
use App\Notifications\EmailChangedNotice;
use App\View\PageMeta;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Account overview and the confirmation link of a new email address. Both need
 * a signed-in, verified member (route group "member").
 */
class AccountController
{
    public const EMAIL_LINK_MINUTES = 60;

    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('site.account.show', [
            'user' => $user,
            // Only the member sees the own warnings (and admins in the backend).
            'warnings' => $user->warnings()->get(),
            'meta' => new PageMeta(
                title: 'Dein Konto',
                description: 'Profil, E-Mail-Adresse und Passwort deines STVC-Kontos.',
                index: false,
            ),
        ]);
    }

    /**
     * Signed link to a new address. The encrypted token binds it to the account and
     * to the address at the time of the request, so it works only once.
     */
    public static function emailConfirmationUrl(User $user, string $newEmail): string
    {
        $token = Crypt::encryptString((string) json_encode([
            'id' => $user->getKey(),
            'email' => $newEmail,
            'current' => sha1((string) $user->email),
        ]));

        return URL::temporarySignedRoute('account.email.confirm', now()->addMinutes(self::EMAIL_LINK_MINUTES), ['token' => $token]);
    }

    public function confirmEmail(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $payload = $request->hasValidSignature() ? self::payload($request->query('token')) : null;

        $valid = $payload !== null
            && $payload['id'] === $user->getKey()
            && hash_equals(sha1((string) $user->email), $payload['current'])
            && ! User::query()->where('email', $payload['email'])->exists();

        if (! $valid) {
            return $this->toSettings(AccountSettings::EMAIL_LINK_INVALID_MESSAGE);
        }

        $old = $user->email;

        try {
            DB::transaction(function () use ($user, $payload, $old): void {
                $user->forceFill(['email' => $payload['email'], 'email_verified_at' => now()])->save();

                // Reset links of the old address must not work any more.
                DB::table('password_reset_tokens')->where('email', (string) $old)->delete();
            });
        } catch (UniqueConstraintViolationException) {
            $user->refresh();

            return $this->toSettings(AccountSettings::EMAIL_LINK_INVALID_MESSAGE);
        }

        // Ruling P11: the old address learns about the change (new address masked).
        if (filled($old)) {
            Notification::route('mail', $old)->notify(new EmailChangedNotice(EmailChangedNotice::mask($payload['email'])));
        }

        return $this->toSettings(AccountSettings::EMAIL_CHANGED_MESSAGE);
    }

    /**
     * @return array{id: int, email: string, current: string}|null
     */
    private static function payload(mixed $token): ?array
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ! is_int($data['id'] ?? null) || ! is_string($data['email'] ?? null) || ! is_string($data['current'] ?? null)) {
            return null;
        }

        return ['id' => $data['id'], 'email' => $data['email'], 'current' => $data['current']];
    }

    private function toSettings(string $message): RedirectResponse
    {
        return redirect()->route('account.settings')->with('status', $message);
    }
}
