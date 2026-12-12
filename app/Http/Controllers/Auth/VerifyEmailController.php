<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\View\PageMeta;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Notice page, signed confirmation link and resending of the verification mail.
 * Ruling P7: registration never logs in, so all of it works for guests; the
 * signed link confirms the address and logs the owner in.
 */
class VerifyEmailController
{
    public const RESEND_MESSAGE = 'Wenn zu dieser Adresse ein unbestätigtes Konto existiert, haben wir den Bestätigungslink noch einmal geschickt.';

    public const INVALID_LINK_MESSAGE = 'Dieser Bestätigungslink ist ungültig oder abgelaufen. Fordere unten einen neuen an.';

    public const ALREADY_VERIFIED_MESSAGE = 'Deine E-Mail-Adresse ist bereits bestätigt. Melde dich einfach an.';

    public const MAX_RESENDS_PER_HOUR = 3;

    /**
     * Only accounts with their own password can be confirmed by mail. Unreclaimed
     * legacy accounts take the reclaim path (Task 4), anonymized ones nothing.
     */
    public static function canVerify(User $user): bool
    {
        return ! $user->isLegacyUnclaimed()
            && ! $user->isAnonymized()
            && filled($user->email)
            && filled($user->getAuthPassword());
    }

    public function notice(Request $request): Response
    {
        return $this->page($request);
    }

    public function verify(Request $request, string $id, string $hash): Response|RedirectResponse
    {
        $user = $request->hasValidSignature() ? User::query()->find($id) : null;

        if ($user === null
            || ! self::canVerify($user)
            || ! hash_equals(sha1((string) $user->getEmailForVerification()), $hash)) {
            return $this->page($request, error: self::INVALID_LINK_MESSAGE, status: 403);
        }

        // Ruling P9: the link logs in only while it confirms the address for the first time,
        // otherwise it would be a reusable login link.
        if ($user->hasVerifiedEmail()) {
            return $this->page($request, info: self::ALREADY_VERIFIED_MESSAGE);
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        Auth::login($user);
        $request->session()->regenerate();

        // Startseite, bis es die Konto-Uebersicht gibt (Task 7).
        return redirect('/')->with('status', 'Danke, deine E-Mail-Adresse ist bestätigt.');
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Signed-in but unverified (e.g. team): just the button, no form.
        if ($user instanceof User) {
            if (! $user->hasVerifiedEmail() && self::canVerify($user)) {
                $user->sendEmailVerificationNotification();
            }

            return back()->with('status', 'Wir haben dir den Bestätigungslink noch einmal geschickt.');
        }

        $data = $request->validate(
            ['email' => ['required', 'string', 'email', 'max:255']],
            ['email.required' => 'Bitte gib deine E-Mail-Adresse ein.', 'email.email' => 'Bitte gib eine gültige E-Mail-Adresse ein.', 'email.max' => 'Bitte gib eine gültige E-Mail-Adresse ein.'],
        );
        $email = Str::lower(trim($data['email']));
        $key = 'verify-resend:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_RESENDS_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return back()->withInput()->withErrors(['email' => "Zu viele Anfragen. Bitte versuche es in {$minutes} Minuten erneut."]);
        }

        RateLimiter::hit($key, 3600);

        $owner = User::query()->where('email', $email)->first();

        // Queued mail (VerifyMemberEmail): the answer time does not reveal the account.
        if ($owner !== null && ! $owner->hasVerifiedEmail() && self::canVerify($owner)) {
            $owner->sendEmailVerificationNotification();
        }

        return back()->with('status', self::RESEND_MESSAGE);
    }

    private function page(Request $request, ?string $error = null, ?string $info = null, int $status = 200): Response
    {
        return response()->view('site.auth.verify-email', [
            'user' => $request->user(),
            'error' => $error,
            'info' => $info,
            'meta' => new PageMeta(
                title: 'E-Mail bestätigen',
                description: 'Bestätige deine E-Mail-Adresse für die STVC-Community.',
                index: false,
            ),
        ], $status);
    }
}
