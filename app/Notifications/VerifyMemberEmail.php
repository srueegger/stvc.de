<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * German verification mail. Queued like RegistrationAttemptForExistingEmail: the
 * answer time of registration and resend must not depend on whether an account
 * exists (no timing oracle).
 */
class VerifyMemberEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $site = (string) config('stvc.site.name');

        return (new MailMessage)
            ->subject('Bitte bestätige deine E-Mail-Adresse')
            ->greeting('Willkommen beim '.$site.'!')
            ->line('Schön, dass du dabei bist. Bitte bestätige noch deine E-Mail-Adresse. Der Link meldet dich gleich an, danach steht dir der Mitgliederbereich offen.')
            ->action('E-Mail-Adresse bestätigen', $url)
            ->line('Der Link ist 60 Minuten gültig. Hast du dich nicht registriert? Dann kannst du diese E-Mail ignorieren.')
            ->salutation('Viele Grüsse, dein '.$site.'-Team');
    }
}
