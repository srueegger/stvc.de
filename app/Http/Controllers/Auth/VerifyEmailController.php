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

    public const MAX_RESENDS_PER_HOUR = 3;

    public function notice(Request $request): Response
    {
        return $this->page($request);
    }

    public function verify(Request $request, string $id, string $hash): Response|RedirectResponse
    {
        $user = $request->hasValidSignature() ? User::query()->find($id) : null;

        if ($user === null
            || $user->isAnonymized()
            || blank($user->email)
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->page($request, self::INVALID_LINK_MESSAGE, 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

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
            if (! $user->hasVerifiedEmail()) {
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

        $owner = User::query()->where('email', $email)->whereNull('anonymized_at')->first();

        if ($owner !== null && ! $owner->hasVerifiedEmail()) {
            $owner->sendEmailVerificationNotification();
        }

        return back()->with('status', self::RESEND_MESSAGE);
    }

    private function page(Request $request, ?string $error = null, int $status = 200): Response
    {
        return response()->view('site.auth.verify-email', [
            'user' => $request->user(),
            'error' => $error,
            'meta' => new PageMeta(
                title: 'E-Mail bestätigen',
                description: 'Bestätige deine E-Mail-Adresse für die STVC-Community.',
                index: false,
            ),
        ], $status);
    }
}
