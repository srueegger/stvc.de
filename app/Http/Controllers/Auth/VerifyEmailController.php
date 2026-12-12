<?php

namespace App\Http\Controllers\Auth;

use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Notice page, signed confirmation link and resending of the verification mail.
 * The notice is open to guests too: the registration answers every case with it.
 */
class VerifyEmailController
{
    public function notice(Request $request): View
    {
        return view('site.auth.verify-email', [
            'user' => $request->user(),
            'meta' => new PageMeta(
                title: 'E-Mail bestätigen',
                description: 'Bestätige deine E-Mail-Adresse für die STVC-Community.',
                index: false,
            ),
        ]);
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('verification.notice')->with('status', 'Danke, deine E-Mail-Adresse ist bestätigt.');
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Wir haben dir den Bestätigungslink noch einmal geschickt.');
    }
}
